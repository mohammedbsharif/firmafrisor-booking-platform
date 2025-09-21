<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
use Carbon\Carbon;

class Booking extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $connection = 'tenant'; // Tenant database

    protected $fillable = [
        'booking_number',
        'customer_id',
        'service_id',
        'location_id',
        'assigned_staff_id',
        'created_by_user_id',
        'start_time',
        'end_time',
        'timezone',
        'duration_minutes',
        'status',
        'cancelled_at',
        'cancellation_reason',
        'cancelled_by_user_id',
        'reschedule_count',
        'original_booking_id',
        'service_price',
        'additional_charges',
        'discount_amount',
        'discount_reason',
        'total_amount',
        'payment_status',
        'payment_method',
        'payment_reference',
        'customer_notes',
        'staff_notes',
        'service_notes',
        'service_details',
        'checked_in_at',
        'service_started_at',
        'service_completed_at',
        'actual_duration_minutes',
        'booking_source',
        'booking_channel',
        'utm_source',
        'utm_campaign',
        'confirmation_sent',
        'reminder_sent',
        'follow_up_sent',
        'last_reminder_sent_at',
        'customer_rating',
        'customer_feedback',
        'feedback_requested_at',
        'feedback_received_at',
        'is_recurring',
        'recurring_group_id',
        'requires_consultation',
        'is_first_visit',
        'vip_treatment',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'cancelled_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'service_started_at' => 'datetime',
        'service_completed_at' => 'datetime',
        'last_reminder_sent_at' => 'datetime',
        'feedback_requested_at' => 'datetime',
        'feedback_received_at' => 'datetime',
        'service_price' => 'decimal:2',
        'additional_charges' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'service_details' => 'array',
        'confirmation_sent' => 'boolean',
        'reminder_sent' => 'boolean',
        'follow_up_sent' => 'boolean',
        'is_recurring' => 'boolean',
        'requires_consultation' => 'boolean',
        'is_first_visit' => 'boolean',
        'vip_treatment' => 'boolean',
    ];

    protected $attributes = [
        'status' => 'pending',
        'payment_status' => 'pending',
        'timezone' => 'Europe/Copenhagen',
        'additional_charges' => 0,
        'discount_amount' => 0,
        'reschedule_count' => 0,
        'booking_source' => 'staff',
        'confirmation_sent' => false,
        'reminder_sent' => false,
        'follow_up_sent' => false,
        'is_recurring' => false,
        'requires_consultation' => false,
        'is_first_visit' => false,
        'vip_treatment' => false,
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_CONFIRMED = 'confirmed';
    const STATUS_CHECKED_IN = 'checked_in';
    const STATUS_IN_PROGRESS = 'in_progress';
    const STATUS_COMPLETED = 'completed';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_NO_SHOW = 'no_show';

    const PAYMENT_STATUS_PENDING = 'pending';
    const PAYMENT_STATUS_PAID = 'paid';
    const PAYMENT_STATUS_PARTIAL = 'partial';
    const PAYMENT_STATUS_REFUNDED = 'refunded';

    const SOURCE_ONLINE = 'online';
    const SOURCE_PHONE = 'phone';
    const SOURCE_WALK_IN = 'walk_in';
    const SOURCE_APP = 'app';
    const SOURCE_STAFF = 'staff';

    /**
     * Get activity log options
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'payment_status', 'total_price', 'booking_date', 'start_time'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get the customer who made this booking
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the service for this booking
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Get the location for this booking
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Get the assigned staff member
     */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    /**
     * Get the user who created this booking
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Get the user who cancelled this booking
     */
    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /**
     * Get the original booking if this is a rescheduled booking
     */
    public function originalBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'original_booking_id');
    }

    /**
     * Get action tokens for this booking
     */
    public function actionTokens()
    {
        return $this->hasMany(ActionToken::class);
    }

    /**
     * Get reminders for this booking
     */
    public function reminders()
    {
        return $this->hasMany(Reminder::class);
    }

    /**
     * Check if booking can be cancelled
     */
    public function canBeCancelled(): bool
    {
        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_COMPLETED])) {
            return false;
        }

        // Allow cancellation up to service's cancellation hours before appointment
        $cancellationHours = $this->service->cancellation_hours ?? 24;
        $cancellationDeadline = $this->start_time->subHours($cancellationHours);

        return now()->isBefore($cancellationDeadline);
    }

    /**
     * Check if booking can be modified
     */
    public function canBeModified(): bool
    {
        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_COMPLETED])) {
            return false;
        }

        // Allow modification up to 48 hours before appointment
        $modificationDeadline = $this->start_time->subHours(48);

        return now()->isBefore($modificationDeadline);
    }

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($booking) {
            if (empty($booking->booking_number)) {
                $booking->booking_number = static::generateBookingNumber();
            }
        });
    }

    /**
     * Generate unique booking number
     */
    public static function generateBookingNumber(): string
    {
        do {
            $number = 'BK' . date('Y') . str_pad(random_int(1, 99999), 5, '0', STR_PAD_LEFT);
        } while (static::where('booking_number', $number)->exists());

        return $number;
    }

    /**
     * Get booking duration in minutes
     */
    public function getDurationAttribute(): int
    {
        return $this->duration_minutes ?? $this->start_time->diffInMinutes($this->end_time);
    }

    /**
     * Get formatted price
     */
    public function getFormattedPriceAttribute(): string
    {
        return number_format($this->total_amount, 0) . ' DKK';
    }

    /**
     * Check if booking is today
     */
    public function getIsTodayAttribute(): bool
    {
        return $this->start_time->isToday();
    }

    /**
     * Check if booking is in the past
     */
    public function getIsPastAttribute(): bool
    {
        return $this->start_time->isPast();
    }

    /**
     * Confirm the booking
     */
    public function confirm(): void
    {
        $this->update([
            'status' => self::STATUS_CONFIRMED,
        ]);
    }

    /**
     * Check in the customer
     */
    public function checkIn(): void
    {
        $this->update([
            'status' => self::STATUS_CHECKED_IN,
            'checked_in_at' => now(),
        ]);
    }

    /**
     * Start the service
     */
    public function startService(): void
    {
        $this->update([
            'status' => self::STATUS_IN_PROGRESS,
            'service_started_at' => now(),
        ]);
    }

    /**
     * Cancel the booking
     */
    public function cancel(string $reason = null, int $cancelledBy = null): void
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'cancellation_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by_user_id' => $cancelledBy,
        ]);
    }

    /**
     * Mark booking as completed
     */
    public function complete(): void
    {
        $completedAt = now();
        $actualDuration = $this->service_started_at ?
            $this->service_started_at->diffInMinutes($completedAt) :
            $this->duration_minutes;

        $this->update([
            'status' => self::STATUS_COMPLETED,
            'service_completed_at' => $completedAt,
            'actual_duration_minutes' => $actualDuration,
        ]);

        // Update customer and service statistics
        $this->customer->updateBookingStats($this->total_amount);
        $this->service->updateBookingStats();
    }

    /**
     * Mark as no-show
     */
    public function markAsNoShow(): void
    {
        $this->update([
            'status' => self::STATUS_NO_SHOW,
        ]);
    }

    /**
     * Scope for today's bookings
     */
    public function scopeToday($query)
    {
        return $query->whereDate('start_time', today());
    }

    /**
     * Scope for bookings by date
     */
    public function scopeByDate($query, $date)
    {
        return $query->whereDate('start_time', $date);
    }

    /**
     * Scope for bookings in date range
     */
    public function scopeDateRange($query, $start, $end)
    {
        return $query->whereBetween('start_time', [$start, $end]);
    }

    /**
     * Scope for upcoming bookings
     */
    public function scopeUpcoming($query)
    {
        return $query->where('start_time', '>', now())
                    ->whereNotIn('status', [self::STATUS_CANCELLED, self::STATUS_COMPLETED]);
    }

    /**
     * Scope for confirmed bookings
     */
    public function scopeConfirmed($query)
    {
        return $query->where('status', self::STATUS_CONFIRMED);
    }

    /**
     * Scope for pending bookings
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope for active bookings (not cancelled)
     */
    public function scopeActive($query)
    {
        return $query->whereNotIn('status', [self::STATUS_CANCELLED]);
    }

    /**
     * Scope for completed bookings
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    /**
     * Scope for bookings by source
     */
    public function scopeBySource($query, string $source)
    {
        return $query->where('booking_source', $source);
    }

    /**
     * Scope for first visit bookings
     */
    public function scopeFirstVisit($query)
    {
        return $query->where('is_first_visit', true);
    }

    /**
     * Scope for VIP bookings
     */
    public function scopeVip($query)
    {
        return $query->where('vip_treatment', true);
    }

    /**
     * Scope for recurring bookings
     */
    public function scopeRecurring($query)
    {
        return $query->where('is_recurring', true);
    }

    /**
     * Scope for bookings needing reminders
     */
    public function scopeNeedsReminder($query, int $hoursAhead = 24)
    {
        return $query->where('reminder_sent', false)
                    ->where('status', self::STATUS_CONFIRMED)
                    ->where('start_time', '>=', now())
                    ->where('start_time', '<=', now()->addHours($hoursAhead));
    }

    /**
     * Add customer rating and feedback
     */
    public function addFeedback(int $rating, string $feedback = null): void
    {
        $this->update([
            'customer_rating' => $rating,
            'customer_feedback' => $feedback,
            'feedback_received_at' => now(),
        ]);

        // Update service rating
        $this->service->updateBookingStats($rating);
    }

    /**
     * Calculate total amount
     */
    public function calculateTotal(): float
    {
        return $this->service_price + $this->additional_charges - $this->discount_amount;
    }

    /**
     * Check if booking can be rescheduled
     */
    public function canBeRescheduled(): bool
    {
        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_COMPLETED, self::STATUS_NO_SHOW])) {
            return false;
        }

        // Allow rescheduling up to service's cancellation hours before appointment
        $cancellationHours = $this->service->cancellation_hours ?? 24;
        $deadline = $this->start_time->subHours($cancellationHours);

        return now()->isBefore($deadline);
    }
}