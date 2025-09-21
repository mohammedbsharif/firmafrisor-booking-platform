<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\GdprCompliant;

class EmailLog extends Model
{
    use GdprCompliant;

    protected $connection = 'tenant';

    protected $fillable = [
        'booking_id',
        'email_type',
        'recipient_email',
        'subject',
        'sent_at',
        'delivered_at',
        'opened_at',
        'clicked_at',
        'bounced_at',
        'bounce_reason',
        'unsubscribed_at',
        'status',
        'provider_message_id',
        'tenant_id',
        'metadata',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'opened_at' => 'datetime',
        'clicked_at' => 'datetime',
        'bounced_at' => 'datetime',
        'unsubscribed_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'status' => 'sent',
    ];

    // Email types
    const TYPE_CONFIRMATION = 'booking_confirmation';
    const TYPE_REMINDER = 'booking_reminder';
    const TYPE_RESCHEDULED = 'booking_rescheduled';
    const TYPE_CANCELLED = 'booking_cancelled';
    const TYPE_FOLLOW_UP = 'booking_follow_up';

    // Email statuses
    const STATUS_SENT = 'sent';
    const STATUS_DELIVERED = 'delivered';
    const STATUS_OPENED = 'opened';
    const STATUS_CLICKED = 'clicked';
    const STATUS_BOUNCED = 'bounced';
    const STATUS_FAILED = 'failed';
    const STATUS_UNSUBSCRIBED = 'unsubscribed';

    /**
     * Get the booking associated with this email
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * GDPR compliant email masking
     */
    protected function getGdprSensitiveAttributes(): array
    {
        return ['recipient_email'];
    }

    /**
     * Scope for specific email type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('email_type', $type);
    }

    /**
     * Scope for sent emails
     */
    public function scopeSent($query)
    {
        return $query->where('status', self::STATUS_SENT);
    }

    /**
     * Scope for delivered emails
     */
    public function scopeDelivered($query)
    {
        return $query->where('status', self::STATUS_DELIVERED);
    }

    /**
     * Scope for opened emails
     */
    public function scopeOpened($query)
    {
        return $query->whereNotNull('opened_at');
    }

    /**
     * Scope for bounced emails
     */
    public function scopeBounced($query)
    {
        return $query->where('status', self::STATUS_BOUNCED);
    }

    /**
     * Scope for date range
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('sent_at', [$startDate, $endDate]);
    }

    /**
     * Mark email as delivered
     */
    public function markAsDelivered(?string $providerMessageId = null): void
    {
        $this->update([
            'status' => self::STATUS_DELIVERED,
            'delivered_at' => now(),
            'provider_message_id' => $providerMessageId,
        ]);
    }

    /**
     * Mark email as opened
     */
    public function markAsOpened(): void
    {
        $this->update([
            'status' => self::STATUS_OPENED,
            'opened_at' => now(),
        ]);
    }

    /**
     * Mark email as clicked
     */
    public function markAsClicked(): void
    {
        $this->update([
            'status' => self::STATUS_CLICKED,
            'clicked_at' => now(),
        ]);
    }

    /**
     * Mark email as bounced
     */
    public function markAsBounced(string $reason = null): void
    {
        $this->update([
            'status' => self::STATUS_BOUNCED,
            'bounced_at' => now(),
            'bounce_reason' => $reason,
        ]);
    }

    /**
     * Mark email as unsubscribed
     */
    public function markAsUnsubscribed(): void
    {
        $this->update([
            'status' => self::STATUS_UNSUBSCRIBED,
            'unsubscribed_at' => now(),
        ]);
    }

    /**
     * Get delivery rate for email type
     */
    public static function getDeliveryRate(string $emailType = null, int $days = 30): float
    {
        $query = static::where('sent_at', '>=', now()->subDays($days));

        if ($emailType) {
            $query->where('email_type', $emailType);
        }

        $totalSent = $query->count();

        if ($totalSent === 0) {
            return 0.0;
        }

        $delivered = $query->where('status', '!=', self::STATUS_FAILED)
                          ->where('status', '!=', self::STATUS_BOUNCED)
                          ->count();

        return round(($delivered / $totalSent) * 100, 2);
    }

    /**
     * Get open rate for email type
     */
    public static function getOpenRate(string $emailType = null, int $days = 30): float
    {
        $query = static::where('sent_at', '>=', now()->subDays($days));

        if ($emailType) {
            $query->where('email_type', $emailType);
        }

        $totalSent = $query->count();

        if ($totalSent === 0) {
            return 0.0;
        }

        $opened = $query->whereNotNull('opened_at')->count();

        return round(($opened / $totalSent) * 100, 2);
    }

    /**
     * Get click rate for email type
     */
    public static function getClickRate(string $emailType = null, int $days = 30): float
    {
        $query = static::where('sent_at', '>=', now()->subDays($days));

        if ($emailType) {
            $query->where('email_type', $emailType);
        }

        $totalSent = $query->count();

        if ($totalSent === 0) {
            return 0.0;
        }

        $clicked = $query->whereNotNull('clicked_at')->count();

        return round(($clicked / $totalSent) * 100, 2);
    }

    /**
     * Get bounce rate for email type
     */
    public static function getBounceRate(string $emailType = null, int $days = 30): float
    {
        $query = static::where('sent_at', '>=', now()->subDays($days));

        if ($emailType) {
            $query->where('email_type', $emailType);
        }

        $totalSent = $query->count();

        if ($totalSent === 0) {
            return 0.0;
        }

        $bounced = $query->where('status', self::STATUS_BOUNCED)->count();

        return round(($bounced / $totalSent) * 100, 2);
    }

    /**
     * Get email statistics summary
     */
    public static function getEmailStatistics(int $days = 30): array
    {
        $types = [
            self::TYPE_CONFIRMATION,
            self::TYPE_REMINDER,
            self::TYPE_RESCHEDULED,
            self::TYPE_CANCELLED,
            self::TYPE_FOLLOW_UP,
        ];

        $stats = [];

        foreach ($types as $type) {
            $stats[$type] = [
                'delivery_rate' => self::getDeliveryRate($type, $days),
                'open_rate' => self::getOpenRate($type, $days),
                'click_rate' => self::getClickRate($type, $days),
                'bounce_rate' => self::getBounceRate($type, $days),
                'total_sent' => static::where('email_type', $type)
                                     ->where('sent_at', '>=', now()->subDays($days))
                                     ->count(),
            ];
        }

        // Overall statistics
        $stats['overall'] = [
            'delivery_rate' => self::getDeliveryRate(null, $days),
            'open_rate' => self::getOpenRate(null, $days),
            'click_rate' => self::getClickRate(null, $days),
            'bounce_rate' => self::getBounceRate(null, $days),
            'total_sent' => static::where('sent_at', '>=', now()->subDays($days))->count(),
        ];

        return $stats;
    }
}