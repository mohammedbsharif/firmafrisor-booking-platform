<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'booking_id',
        'customer_id',
        'type',
        'scheduled_for',
        'sent_at',
        'status',
        'delivery_method',
        'email_enabled',
        'sms_enabled',
        'push_enabled',
        'subject',
        'message',
        'variables',
        'template_name',
        'email_message_id',
        'sms_message_id',
        'email_delivered',
        'sms_delivered',
        'email_delivered_at',
        'sms_delivered_at',
        'email_opened',
        'email_clicked',
        'email_opened_at',
        'email_clicked_at',
        'click_count',
        'retry_count',
        'max_retries',
        'next_retry_at',
        'failure_reason',
        'delivery_errors',
        'is_promotional',
        'respect_quiet_hours',
        'earliest_send_time',
        'latest_send_time',
        'campaign_id',
        'variant',
        'analytics_data',
    ];

    protected $casts = [
        'scheduled_for' => 'datetime',
        'sent_at' => 'datetime',
        'email_delivered_at' => 'datetime',
        'sms_delivered_at' => 'datetime',
        'email_opened_at' => 'datetime',
        'email_clicked_at' => 'datetime',
        'next_retry_at' => 'datetime',
        'email_enabled' => 'boolean',
        'sms_enabled' => 'boolean',
        'push_enabled' => 'boolean',
        'email_delivered' => 'boolean',
        'sms_delivered' => 'boolean',
        'email_opened' => 'boolean',
        'email_clicked' => 'boolean',
        'is_promotional' => 'boolean',
        'respect_quiet_hours' => 'boolean',
        'variables' => 'array',
        'delivery_errors' => 'array',
        'analytics_data' => 'array',
        'earliest_send_time' => 'datetime:H:i',
        'latest_send_time' => 'datetime:H:i',
    ];

    protected $attributes = [
        'status' => 'pending',
        'delivery_method' => 'email',
        'email_enabled' => true,
        'sms_enabled' => false,
        'push_enabled' => false,
        'email_delivered' => false,
        'sms_delivered' => false,
        'email_opened' => false,
        'email_clicked' => false,
        'click_count' => 0,
        'retry_count' => 0,
        'max_retries' => 3,
        'is_promotional' => false,
        'respect_quiet_hours' => true,
        'earliest_send_time' => '08:00',
        'latest_send_time' => '20:00',
        'variant' => 'default',
    ];

    const TYPE_BOOKING_CONFIRMATION = 'booking_confirmation';
    const TYPE_APPOINTMENT_REMINDER_24H = 'appointment_reminder_24h';
    const TYPE_APPOINTMENT_REMINDER_2H = 'appointment_reminder_2h';
    const TYPE_CHECK_IN_REMINDER = 'check_in_reminder';
    const TYPE_FOLLOW_UP_SURVEY = 'follow_up_survey';
    const TYPE_REBOOKING_SUGGESTION = 'rebooking_suggestion';
    const TYPE_BIRTHDAY_GREETING = 'birthday_greeting';
    const TYPE_SERVICE_MAINTENANCE = 'service_maintenance';

    const STATUS_PENDING = 'pending';
    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';
    const STATUS_CANCELLED = 'cancelled';

    const DELIVERY_EMAIL = 'email';
    const DELIVERY_SMS = 'sms';
    const DELIVERY_PUSH = 'push';
    const DELIVERY_BOTH = 'both';

    /**
     * Get the booking this reminder belongs to
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Get the customer this reminder belongs to
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Check if reminder is ready to send
     */
    public function isReadyToSend(): bool
    {
        if ($this->status !== self::STATUS_PENDING) {
            return false;
        }

        if ($this->scheduled_for->isFuture()) {
            return false;
        }

        // Check quiet hours
        if ($this->respect_quiet_hours) {
            $currentTime = now()->format('H:i');
            if ($currentTime < $this->earliest_send_time || $currentTime > $this->latest_send_time) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if reminder has failed too many times
     */
    public function hasMaxRetries(): bool
    {
        return $this->retry_count >= $this->max_retries;
    }

    /**
     * Mark as sent
     */
    public function markAsSent(): void
    {
        $this->update([
            'status' => self::STATUS_SENT,
            'sent_at' => now(),
        ]);
    }

    /**
     * Mark as failed
     */
    public function markAsFailed(string $reason, array $errorDetails = []): void
    {
        $errors = $this->delivery_errors ?? [];
        $errors[] = [
            'attempt' => $this->retry_count + 1,
            'failed_at' => now()->toISOString(),
            'reason' => $reason,
            'details' => $errorDetails,
        ];

        $this->increment('retry_count');

        $updateData = [
            'failure_reason' => $reason,
            'delivery_errors' => $errors,
        ];

        // Schedule retry if under max retries
        if (!$this->hasMaxRetries()) {
            $updateData['next_retry_at'] = now()->addMinutes(15 * $this->retry_count); // Exponential backoff
        } else {
            $updateData['status'] = self::STATUS_FAILED;
        }

        $this->update($updateData);
    }

    /**
     * Cancel the reminder
     */
    public function cancel(): void
    {
        $this->update(['status' => self::STATUS_CANCELLED]);
    }

    /**
     * Mark email as delivered
     */
    public function markEmailDelivered(string $messageId = null): void
    {
        $this->update([
            'email_delivered' => true,
            'email_delivered_at' => now(),
            'email_message_id' => $messageId,
        ]);
    }

    /**
     * Mark SMS as delivered
     */
    public function markSmsDelivered(string $messageId = null): void
    {
        $this->update([
            'sms_delivered' => true,
            'sms_delivered_at' => now(),
            'sms_message_id' => $messageId,
        ]);
    }

    /**
     * Track email open
     */
    public function trackEmailOpen(): void
    {
        if (!$this->email_opened) {
            $this->update([
                'email_opened' => true,
                'email_opened_at' => now(),
            ]);
        }
    }

    /**
     * Track email click
     */
    public function trackEmailClick(): void
    {
        $this->increment('click_count');

        if (!$this->email_clicked) {
            $this->update([
                'email_clicked' => true,
                'email_clicked_at' => now(),
            ]);
        }
    }

    /**
     * Replace variables in message
     */
    public function getProcessedMessage(): string
    {
        $message = $this->message;
        $variables = $this->variables ?? [];

        // Add default variables
        if ($this->booking) {
            $variables = array_merge($variables, [
                'booking_number' => $this->booking->booking_number,
                'service_name' => $this->booking->service->name,
                'appointment_time' => $this->booking->start_time->format('d/m/Y H:i'),
                'location_name' => $this->booking->location->name,
                'staff_name' => $this->booking->assignedStaff->full_name ?? 'Staff',
            ]);
        }

        if ($this->customer) {
            $variables = array_merge($variables, [
                'customer_name' => $this->customer->first_name,
                'customer_full_name' => $this->customer->full_name,
            ]);
        }

        foreach ($variables as $key => $value) {
            $message = str_replace('{{' . $key . '}}', $value, $message);
        }

        return $message;
    }

    /**
     * Get processed subject
     */
    public function getProcessedSubject(): string
    {
        if (!$this->subject) {
            return '';
        }

        $subject = $this->subject;
        $variables = $this->variables ?? [];

        foreach ($variables as $key => $value) {
            $subject = str_replace('{{' . $key . '}}', $value, $subject);
        }

        return $subject;
    }

    /**
     * Create reminder for booking confirmation
     */
    public static function createForBookingConfirmation(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_BOOKING_CONFIRMATION,
            'scheduled_for' => now(),
            'subject' => 'Booking Confirmation - {{service_name}}',
            'message' => 'Hi {{customer_name}}, your booking for {{service_name}} on {{appointment_time}} has been confirmed.',
            'template_name' => 'booking_confirmation',
        ]);
    }

    /**
     * Create 24-hour reminder
     */
    public static function createFor24HReminder(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_APPOINTMENT_REMINDER_24H,
            'scheduled_for' => $booking->start_time->subHours(24),
            'subject' => 'Appointment Reminder - Tomorrow',
            'message' => 'Hi {{customer_name}}, this is a reminder that you have an appointment for {{service_name}} tomorrow at {{appointment_time}}.',
            'template_name' => 'appointment_reminder_24h',
        ]);
    }

    /**
     * Create 2-hour reminder
     */
    public static function createFor2HReminder(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_APPOINTMENT_REMINDER_2H,
            'scheduled_for' => $booking->start_time->subHours(2),
            'subject' => 'Appointment Starting Soon',
            'message' => 'Hi {{customer_name}}, your appointment for {{service_name}} starts in 2 hours at {{appointment_time}}.',
            'template_name' => 'appointment_reminder_2h',
            'delivery_method' => self::DELIVERY_SMS,
            'sms_enabled' => true,
            'email_enabled' => false,
        ]);
    }

    /**
     * Scope for pending reminders
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope for sent reminders
     */
    public function scopeSent($query)
    {
        return $query->where('status', self::STATUS_SENT);
    }

    /**
     * Scope for failed reminders
     */
    public function scopeFailed($query)
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    /**
     * Scope for reminders ready to send
     */
    public function scopeReadyToSend($query)
    {
        return $query->where('status', self::STATUS_PENDING)
                    ->where('scheduled_for', '<=', now());
    }

    /**
     * Scope for reminders needing retry
     */
    public function scopeNeedsRetry($query)
    {
        return $query->where('status', self::STATUS_PENDING)
                    ->where('retry_count', '>', 0)
                    ->where('next_retry_at', '<=', now())
                    ->whereColumn('retry_count', '<', 'max_retries');
    }

    /**
     * Scope for promotional reminders
     */
    public function scopePromotional($query)
    {
        return $query->where('is_promotional', true);
    }

    /**
     * Scope by delivery method
     */
    public function scopeByDeliveryMethod($query, string $method)
    {
        return $query->where('delivery_method', $method);
    }

    /**
     * Scope by type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for campaign analytics
     */
    public function scopeByCampaign($query, string $campaignId)
    {
        return $query->where('campaign_id', $campaignId);
    }
}