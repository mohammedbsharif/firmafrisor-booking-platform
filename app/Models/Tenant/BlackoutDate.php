<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlackoutDate extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'location_id',
        'user_id',
        'name',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'type',
        'reason',
        'notes',
        'is_recurring',
        'recurrence_type',
        'status',
        'approved_by',
        'approved_at',
        'booking_action',
        'notify_customers',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
        'is_recurring' => 'boolean',
        'approved_at' => 'datetime',
        'notify_customers' => 'boolean',
    ];

    protected $attributes = [
        'type' => 'holiday',
        'is_recurring' => false,
        'recurrence_type' => 'none',
        'status' => 'approved',
        'booking_action' => 'block_new',
        'notify_customers' => true,
    ];

    /**
     * Get the location this blackout belongs to
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Get the user this blackout belongs to
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who approved this blackout
     */
    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Check if blackout is active on a specific date
     */
    public function isActiveOn(\DateTime $date): bool
    {
        if ($this->status !== 'approved') {
            return false;
        }

        $checkDate = $date->format('Y-m-d');

        // Check if date falls within the blackout period
        if ($checkDate >= $this->start_date->format('Y-m-d') &&
            $checkDate <= $this->end_date->format('Y-m-d')) {
            return true;
        }

        // Check recurring blackouts
        if ($this->is_recurring && $this->recurrence_type === 'yearly') {
            $startMonth = $this->start_date->format('m-d');
            $endMonth = $this->end_date->format('m-d');
            $checkMonth = $date->format('m-d');

            if ($startMonth <= $endMonth) {
                // Same year range (e.g., 12-20 to 12-25)
                return $checkMonth >= $startMonth && $checkMonth <= $endMonth;
            } else {
                // Cross-year range (e.g., 12-20 to 01-05)
                return $checkMonth >= $startMonth || $checkMonth <= $endMonth;
            }
        }

        return false;
    }

    /**
     * Check if blackout affects a specific time on a date
     */
    public function affectsTime(\DateTime $dateTime): bool
    {
        if (!$this->isActiveOn($dateTime)) {
            return false;
        }

        // If no specific times are set, the entire day is blocked
        if (!$this->start_time || !$this->end_time) {
            return true;
        }

        $checkTime = $dateTime->format('H:i');
        $startTime = $this->start_time->format('H:i');
        $endTime = $this->end_time->format('H:i');

        return $checkTime >= $startTime && $checkTime <= $endTime;
    }

    /**
     * Get duration in days
     */
    public function getDurationInDays(): int
    {
        return $this->start_date->diffInDays($this->end_date) + 1;
    }

    /**
     * Check if blackout is a full day
     */
    public function isFullDay(): bool
    {
        return !$this->start_time || !$this->end_time;
    }

    /**
     * Check if blackout is approved
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if blackout is pending approval
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Approve the blackout
     */
    public function approve(int $userId): void
    {
        $this->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);
    }

    /**
     * Reject the blackout
     */
    public function reject(): void
    {
        $this->update([
            'status' => 'rejected',
            'approved_by' => null,
            'approved_at' => null,
        ]);
    }

    /**
     * Get affected bookings for this blackout period
     */
    public function getAffectedBookings()
    {
        $query = Booking::whereBetween('start_time', [
            $this->start_date->format('Y-m-d') . ' 00:00:00',
            $this->end_date->format('Y-m-d') . ' 23:59:59'
        ]);

        if ($this->location_id) {
            $query->where('location_id', $this->location_id);
        }

        if ($this->user_id) {
            $query->where('assigned_staff_id', $this->user_id);
        }

        // Filter by time if specific times are set
        if ($this->start_time && $this->end_time) {
            $query->where(function ($q) {
                $q->whereTime('start_time', '>=', $this->start_time)
                  ->whereTime('end_time', '<=', $this->end_time);
            });
        }

        return $query->get();
    }

    /**
     * Scope for active blackouts
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for pending blackouts
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for blackouts by type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for recurring blackouts
     */
    public function scopeRecurring($query)
    {
        return $query->where('is_recurring', true);
    }

    /**
     * Scope for blackouts on a specific date
     */
    public function scopeOnDate($query, \DateTime $date)
    {
        $dateStr = $date->format('Y-m-d');

        return $query->where(function ($q) use ($dateStr, $date) {
            // Regular blackouts
            $q->where(function ($subQ) use ($dateStr) {
                $subQ->where('start_date', '<=', $dateStr)
                     ->where('end_date', '>=', $dateStr)
                     ->where('is_recurring', false);
            });

            // Yearly recurring blackouts
            $q->orWhere(function ($subQ) use ($date) {
                $monthDay = $date->format('m-d');
                $subQ->where('is_recurring', true)
                     ->where('recurrence_type', 'yearly')
                     ->whereRaw("DATE_FORMAT(start_date, '%m-%d') <= ? AND DATE_FORMAT(end_date, '%m-%d') >= ?",
                               [$monthDay, $monthDay]);
            });
        });
    }

    /**
     * Scope for blackouts in date range
     */
    public function scopeDateRange($query, \DateTime $start, \DateTime $end)
    {
        return $query->where(function ($q) use ($start, $end) {
            $q->whereBetween('start_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
              ->orWhereBetween('end_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
              ->orWhere(function ($subQ) use ($start, $end) {
                  $subQ->where('start_date', '<=', $start->format('Y-m-d'))
                       ->where('end_date', '>=', $end->format('Y-m-d'));
              });
        });
    }

    /**
     * Scope for location blackouts
     */
    public function scopeForLocation($query, int $locationId)
    {
        return $query->where('location_id', $locationId);
    }

    /**
     * Scope for user blackouts
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for upcoming blackouts
     */
    public function scopeUpcoming($query, int $days = 30)
    {
        return $query->where('start_date', '>=', now()->format('Y-m-d'))
                    ->where('start_date', '<=', now()->addDays($days)->format('Y-m-d'));
    }
}