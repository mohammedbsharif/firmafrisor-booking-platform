<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class ActionToken extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'booking_id',
        'customer_id',
        'token',
        'type',
        'expires_at',
        'used_at',
        'is_active',
        'max_uses',
        'use_count',
        'ip_address',
        'user_agent',
        'usage_log',
        'payload',
        'redirect_url',
        'delivery_method',
        'sent_at',
        'delivered',
        'delivery_reference',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'sent_at' => 'datetime',
        'is_active' => 'boolean',
        'delivered' => 'boolean',
        'usage_log' => 'array',
        'payload' => 'array',
    ];

    protected $attributes = [
        'is_active' => true,
        'max_uses' => 1,
        'use_count' => 0,
        'delivered' => false,
    ];

    const TYPE_BOOKING_CONFIRMATION = 'booking_confirmation';
    const TYPE_BOOKING_CANCELLATION = 'booking_cancellation';
    const TYPE_BOOKING_RESCHEDULE = 'booking_reschedule';
    const TYPE_FEEDBACK_REQUEST = 'feedback_request';
    const TYPE_BOOKING_REMINDER = 'booking_reminder';
    const TYPE_CHECK_IN = 'check_in';
    const TYPE_PAYMENT_LINK = 'payment_link';
    const TYPE_COMBINED_ACTION = 'combined_action';

    // Security constants
    const MAX_DAILY_ATTEMPTS = 10;
    const RATE_LIMIT_WINDOW = 300; // 5 minutes
    const TOKEN_LENGTH = 64;

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($token) {
            if (empty($token->token)) {
                $token->token = static::generateToken();
            }

            if (empty($token->expires_at)) {
                $token->expires_at = now()->addDays(7); // Default 7 days expiry
            }
        });
    }

    /**
     * Generate a cryptographically secure token
     */
    public static function generateToken(): string
    {
        do {
            // Use cryptographically secure random generation
            $token = bin2hex(random_bytes(self::TOKEN_LENGTH / 2));
        } while (static::where('token', $token)->exists());

        return $token;
    }

    /**
     * Get the booking this token belongs to
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Get the customer this token belongs to
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Check if token is valid with security checks
     */
    public function isValid(string $ipAddress = null): bool
    {
        // Basic validity checks
        if (!$this->is_active || $this->isExpired() || $this->use_count >= $this->max_uses) {
            return false;
        }

        // Check if booking still exists and is in valid state
        if (!$this->booking || $this->booking->trashed()) {
            return false;
        }

        // IP address validation (if configured)
        if ($ipAddress && config('booking.tokens.validate_ip', false)) {
            if ($this->ip_address && $this->ip_address !== $ipAddress) {
                Log::warning('Token IP mismatch', [
                    'token_id' => $this->id,
                    'expected_ip' => $this->ip_address,
                    'actual_ip' => $ipAddress
                ]);
                return false;
            }
        }

        // Rate limiting check
        if ($this->isRateLimited($ipAddress)) {
            return false;
        }

        return true;
    }

    /**
     * Check if token is expired
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Check if token has been used
     */
    public function isUsed(): bool
    {
        return $this->used_at !== null;
    }

    /**
     * Use the token with enhanced security logging
     */
    public function use(array $context = []): bool
    {
        if (!$this->isValid($context['ip'] ?? null)) {
            $this->logSecurityEvent('token_use_failed', $context);
            return false;
        }

        // Log successful token usage
        $this->logSecurityEvent('token_used', $context);

        $this->increment('use_count');

        $usageEntry = [
            'used_at' => now()->toISOString(),
            'ip_address' => $context['ip'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
            'action' => $context['action'] ?? null,
            'context' => $context,
        ];

        $usageLog = $this->usage_log ?? [];
        $usageLog[] = $usageEntry;

        $this->update([
            'used_at' => now(),
            'usage_log' => $usageLog,
            'ip_address' => $context['ip'] ?? $this->ip_address,
            'user_agent' => $context['user_agent'] ?? $this->user_agent,
        ]);

        // Deactivate if max uses reached
        if ($this->use_count >= $this->max_uses) {
            $this->update(['is_active' => false]);
        }

        return true;
    }

    /**
     * Invalidate the token
     */
    public function invalidate(): void
    {
        $this->update(['is_active' => false]);
    }

    /**
     * Mark as delivered
     */
    public function markAsDelivered(string $deliveryReference = null): void
    {
        $this->update([
            'delivered' => true,
            'delivery_reference' => $deliveryReference,
        ]);
    }

    /**
     * Get the action URL for this token
     */
    public function getActionUrl(): string
    {
        $baseUrl = config('app.url');
        return "{$baseUrl}/action/{$this->token}";
    }

    /**
     * Extend expiry time
     */
    public function extendExpiry(int $days): void
    {
        $this->update([
            'expires_at' => $this->expires_at->addDays($days),
        ]);
    }

    /**
     * Create a token for booking confirmation
     */
    public static function createForBookingConfirmation(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_BOOKING_CONFIRMATION,
            'expires_at' => now()->addDays(30),
            'payload' => [
                'booking_number' => $booking->booking_number,
                'action' => 'confirm',
            ],
        ]);
    }

    /**
     * Create a token for booking cancellation
     */
    public static function createForBookingCancellation(Booking $booking): self
    {
        $cancellationHours = $booking->service->cancellation_hours ?? 2;

        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_BOOKING_CANCELLATION,
            'expires_at' => $booking->start_time->subHours($cancellationHours),
            'payload' => [
                'booking_number' => $booking->booking_number,
                'action' => 'cancel',
                'cancellation_hours' => $cancellationHours,
            ],
        ]);
    }

    /**
     * Create a token for feedback request
     */
    public static function createForFeedback(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_FEEDBACK_REQUEST,
            'expires_at' => now()->addDays(30),
            'max_uses' => 3, // Allow multiple attempts
            'payload' => [
                'booking_number' => $booking->booking_number,
                'action' => 'feedback',
            ],
        ]);
    }

    /**
     * Create a token for check-in
     */
    public static function createForCheckIn(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_CHECK_IN,
            'expires_at' => $booking->start_time->addHours(1), // Valid for 1 hour after appointment
            'payload' => [
                'booking_number' => $booking->booking_number,
                'action' => 'check_in',
            ],
        ]);
    }

    /**
     * Scope for valid tokens
     */
    public function scopeValid($query)
    {
        return $query->where('is_active', true)
                    ->where('expires_at', '>', now())
                    ->whereRaw('use_count < max_uses');
    }

    /**
     * Scope for expired tokens
     */
    public function scopeExpired($query)
    {
        return $query->where('expires_at', '<=', now());
    }

    /**
     * Scope for used tokens
     */
    public function scopeUsed($query)
    {
        return $query->whereNotNull('used_at');
    }

    /**
     * Scope for tokens by type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for delivered tokens
     */
    public function scopeDelivered($query)
    {
        return $query->where('delivered', true);
    }

    /**
     * Scope for tokens needing cleanup
     */
    public function scopeNeedsCleanup($query, int $daysOld = 30)
    {
        return $query->where('expires_at', '<=', now()->subDays($daysOld))
                    ->where('is_active', false);
    }

    /**
     * Check if token is rate limited
     */
    protected function isRateLimited(string $ipAddress = null): bool
    {
        if (!$ipAddress) {
            return false;
        }

        $cacheKey = "token_rate_limit:{$ipAddress}";
        $attempts = Cache::get($cacheKey, 0);

        return $attempts >= self::MAX_DAILY_ATTEMPTS;
    }

    /**
     * Increment rate limiting counter
     */
    protected function incrementRateLimit(string $ipAddress = null): void
    {
        if (!$ipAddress) {
            return;
        }

        $cacheKey = "token_rate_limit:{$ipAddress}";
        $ttl = now()->endOfDay()->diffInSeconds();

        Cache::remember($cacheKey, $ttl, function () {
            return 0;
        });

        Cache::increment($cacheKey);
    }

    /**
     * Log security events
     */
    protected function logSecurityEvent(string $event, array $context = []): void
    {
        SecurityEvent::create([
            'event_type' => $event,
            'model_type' => 'ActionToken',
            'model_id' => $this->id,
            'ip_address' => $context['ip'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
            'context' => array_merge($context, [
                'token_type' => $this->type,
                'booking_id' => $this->booking_id,
                'customer_id' => $this->customer_id,
            ]),
        ]);
    }

    /**
     * Check if cancellation is allowed based on policy
     */
    public function canCancel(): array
    {
        $booking = $this->booking;

        if (!$booking) {
            return ['allowed' => false, 'reason' => 'Booking ikke fundet'];
        }

        if ($booking->status === Booking::STATUS_CANCELLED) {
            return ['allowed' => false, 'reason' => 'Booking er allerede aflyst'];
        }

        if ($booking->status === Booking::STATUS_COMPLETED) {
            return ['allowed' => false, 'reason' => 'Booking er allerede gennemført'];
        }

        // Check minimum notice period
        $cancellationHours = $booking->service->cancellation_hours ?? 2;
        $deadline = $booking->start_time->subHours($cancellationHours);

        if (now()->isAfter($deadline)) {
            return [
                'allowed' => false,
                'reason' => "Aflysning skal ske senest {$cancellationHours} timer før tiden"
            ];
        }

        // Grace period for recent bookings
        $graceMinutes = config('booking.cancellation.grace_period_minutes', 15);
        if ($booking->created_at->diffInMinutes(now()) <= $graceMinutes) {
            return ['allowed' => true, 'reason' => 'Inden for aflysningsfrist'];
        }

        return ['allowed' => true, 'reason' => 'Aflysning tilladt'];
    }

    /**
     * Check if reschedule is allowed based on policy
     */
    public function canReschedule(): array
    {
        $booking = $this->booking;

        if (!$booking) {
            return ['allowed' => false, 'reason' => 'Booking ikke fundet'];
        }

        if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_COMPLETED, Booking::STATUS_NO_SHOW])) {
            return ['allowed' => false, 'reason' => 'Booking kan ikke flyttes'];
        }

        // Check maximum reschedules
        $maxReschedules = config('booking.reschedule.max_per_booking', 2);
        if ($booking->reschedule_count >= $maxReschedules) {
            return [
                'allowed' => false,
                'reason' => "Maximum antal flytninger ({$maxReschedules}) er nået"
            ];
        }

        // Check minimum notice period
        $rescheduleHours = $booking->service->cancellation_hours ?? 2;
        $deadline = $booking->start_time->subHours($rescheduleHours);

        if (now()->isAfter($deadline)) {
            return [
                'allowed' => false,
                'reason' => "Flytning skal ske senest {$rescheduleHours} timer før tiden"
            ];
        }

        return ['allowed' => true, 'reason' => 'Flytning tilladt'];
    }

    /**
     * Create a token for booking reschedule
     */
    public static function createForBookingReschedule(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_BOOKING_RESCHEDULE,
            'expires_at' => $booking->start_time->subHours(2), // Can't reschedule within 2h
            'payload' => [
                'booking_number' => $booking->booking_number,
                'action' => 'reschedule',
                'max_reschedules' => config('booking.reschedule.max_per_booking', 2),
                'current_reschedules' => $booking->reschedule_count,
            ],
        ]);
    }

    /**
     * Create a combined action token (reschedule + cancel)
     */
    public static function createForCombinedActions(Booking $booking): self
    {
        return static::create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'type' => self::TYPE_COMBINED_ACTION,
            'expires_at' => now()->addDays(30),
            'payload' => [
                'booking_number' => $booking->booking_number,
                'actions' => ['reschedule', 'cancel'],
            ],
        ]);
    }

    /**
     * Get type-specific action URLs
     */
    public function getActionUrls(): array
    {
        $baseUrl = rtrim(config('app.url'), '/');

        switch ($this->type) {
            case self::TYPE_BOOKING_CANCELLATION:
                return [
                    'cancel' => "{$baseUrl}/c/{$this->token}"
                ];

            case self::TYPE_BOOKING_RESCHEDULE:
                return [
                    'reschedule' => "{$baseUrl}/r/{$this->token}"
                ];

            case self::TYPE_COMBINED_ACTION:
                return [
                    'reschedule' => "{$baseUrl}/r/{$this->token}",
                    'cancel' => "{$baseUrl}/c/{$this->token}",
                    'combined' => "{$baseUrl}/action/{$this->token}"
                ];

            default:
                return [
                    'action' => "{$baseUrl}/action/{$this->token}"
                ];
        }
    }

    /**
     * Generate tokens for new booking
     */
    public static function generateBookingTokens(Booking $booking): array
    {
        $tokens = [];

        // Create combined action token (most common use case)
        $tokens['combined'] = static::createForCombinedActions($booking);

        // Also create individual tokens for direct links
        $tokens['reschedule'] = static::createForBookingReschedule($booking);
        $tokens['cancel'] = static::createForBookingCancellation($booking);

        return $tokens;
    }
}