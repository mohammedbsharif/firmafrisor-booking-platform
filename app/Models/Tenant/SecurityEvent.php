<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class SecurityEvent extends Model
{
    protected $connection = 'tenant';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'event_type',
        'severity',
        'ip_address',
        'user_agent',
        'event_data',
        'location_data',
        'is_suspicious',
        'risk_score',
        'occurred_at',
    ];

    protected $casts = [
        'event_data' => 'array',
        'location_data' => 'array',
        'is_suspicious' => 'boolean',
        'occurred_at' => 'datetime',
    ];

    // Event types
    const EVENT_LOGIN = 'login';
    const EVENT_LOGOUT = 'logout';
    const EVENT_LOGIN_FAILED = 'login_failed';
    const EVENT_PASSWORD_CHANGED = 'password_changed';
    const EVENT_2FA_ENABLED = 'two_factor_enabled';
    const EVENT_2FA_DISABLED = 'two_factor_disabled';
    const EVENT_2FA_FAILED = 'two_factor_failed';
    const EVENT_ACCOUNT_LOCKED = 'account_locked';
    const EVENT_ACCOUNT_UNLOCKED = 'account_unlocked';
    const EVENT_PROFILE_UPDATED = 'profile_updated';
    const EVENT_PERMISSION_CHANGED = 'permission_changed';
    const EVENT_SESSION_EXPIRED = 'session_expired';
    const EVENT_SUSPICIOUS_ACTIVITY = 'suspicious_activity';

    // Severity levels
    const SEVERITY_LOW = 'low';
    const SEVERITY_MEDIUM = 'medium';
    const SEVERITY_HIGH = 'high';
    const SEVERITY_CRITICAL = 'critical';

    /**
     * Get the user that owns the security event
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope for recent events
     */
    public function scopeRecent(Builder $query, int $hours = 24): Builder
    {
        return $query->where('occurred_at', '>=', now()->subHours($hours));
    }

    /**
     * Scope for suspicious events
     */
    public function scopeSuspicious(Builder $query): Builder
    {
        return $query->where('is_suspicious', true);
    }

    /**
     * Scope for high severity events
     */
    public function scopeHighSeverity(Builder $query): Builder
    {
        return $query->whereIn('severity', [self::SEVERITY_HIGH, self::SEVERITY_CRITICAL]);
    }

    /**
     * Scope by event type
     */
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('event_type', $type);
    }

    /**
     * Scope by severity
     */
    public function scopeBySeverity(Builder $query, string $severity): Builder
    {
        return $query->where('severity', $severity);
    }

    /**
     * Log a security event
     */
    public static function log(
        string $eventType,
        ?int $userId = null,
        string $severity = self::SEVERITY_LOW,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $eventData = null,
        ?array $locationData = null,
        bool $isSuspicious = false,
        ?string $riskScore = null
    ): self {
        return self::create([
            'user_id' => $userId,
            'event_type' => $eventType,
            'severity' => $severity,
            'ip_address' => $ipAddress ?? request()->ip(),
            'user_agent' => $userAgent ?? request()->header('User-Agent'),
            'event_data' => $eventData,
            'location_data' => $locationData,
            'is_suspicious' => $isSuspicious,
            'risk_score' => $riskScore,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Log login event
     */
    public static function logLogin(int $userId, bool $successful = true, ?array $metadata = null): self
    {
        return self::log(
            $successful ? self::EVENT_LOGIN : self::EVENT_LOGIN_FAILED,
            $userId,
            $successful ? self::SEVERITY_LOW : self::SEVERITY_MEDIUM,
            eventData: $metadata
        );
    }

    /**
     * Log logout event
     */
    public static function logLogout(int $userId, ?array $metadata = null): self
    {
        return self::log(
            self::EVENT_LOGOUT,
            $userId,
            self::SEVERITY_LOW,
            eventData: $metadata
        );
    }

    /**
     * Log password change
     */
    public static function logPasswordChange(int $userId, ?array $metadata = null): self
    {
        return self::log(
            self::EVENT_PASSWORD_CHANGED,
            $userId,
            self::SEVERITY_MEDIUM,
            eventData: $metadata
        );
    }

    /**
     * Log 2FA event
     */
    public static function log2FA(int $userId, bool $enabled, ?array $metadata = null): self
    {
        return self::log(
            $enabled ? self::EVENT_2FA_ENABLED : self::EVENT_2FA_DISABLED,
            $userId,
            self::SEVERITY_MEDIUM,
            eventData: $metadata
        );
    }

    /**
     * Log account lock/unlock
     */
    public static function logAccountLock(int $userId, bool $locked, ?array $metadata = null): self
    {
        return self::log(
            $locked ? self::EVENT_ACCOUNT_LOCKED : self::EVENT_ACCOUNT_UNLOCKED,
            $userId,
            $locked ? self::SEVERITY_HIGH : self::SEVERITY_MEDIUM,
            eventData: $metadata
        );
    }

    /**
     * Log suspicious activity
     */
    public static function logSuspiciousActivity(
        ?int $userId,
        string $description,
        ?array $metadata = null,
        string $severity = self::SEVERITY_HIGH
    ): self {
        $eventData = array_merge(['description' => $description], $metadata ?? []);

        return self::log(
            self::EVENT_SUSPICIOUS_ACTIVITY,
            $userId,
            $severity,
            eventData: $eventData,
            isSuspicious: true
        );
    }

    /**
     * Get event statistics
     */
    public static function getStatistics(int $hours = 24): array
    {
        $startTime = now()->subHours($hours);

        return [
            'total_events' => self::where('occurred_at', '>=', $startTime)->count(),
            'suspicious_events' => self::suspicious()->where('occurred_at', '>=', $startTime)->count(),
            'high_severity_events' => self::highSeverity()->where('occurred_at', '>=', $startTime)->count(),
            'login_events' => self::byType(self::EVENT_LOGIN)->where('occurred_at', '>=', $startTime)->count(),
            'failed_login_events' => self::byType(self::EVENT_LOGIN_FAILED)->where('occurred_at', '>=', $startTime)->count(),
            'unique_users' => self::where('occurred_at', '>=', $startTime)->whereNotNull('user_id')->distinct('user_id')->count(),
            'unique_ips' => self::where('occurred_at', '>=', $startTime)->distinct('ip_address')->count(),
        ];
    }

    /**
     * Clean up old security events
     */
    public static function cleanupOld(int $days = 90): int
    {
        return self::where('occurred_at', '<', now()->subDays($days))->delete();
    }

    /**
     * Get formatted event description
     */
    public function getDescriptionAttribute(): string
    {
        $descriptions = [
            self::EVENT_LOGIN => 'User logged in',
            self::EVENT_LOGOUT => 'User logged out',
            self::EVENT_LOGIN_FAILED => 'Failed login attempt',
            self::EVENT_PASSWORD_CHANGED => 'Password changed',
            self::EVENT_2FA_ENABLED => 'Two-factor authentication enabled',
            self::EVENT_2FA_DISABLED => 'Two-factor authentication disabled',
            self::EVENT_2FA_FAILED => 'Two-factor authentication failed',
            self::EVENT_ACCOUNT_LOCKED => 'Account locked',
            self::EVENT_ACCOUNT_UNLOCKED => 'Account unlocked',
            self::EVENT_PROFILE_UPDATED => 'Profile updated',
            self::EVENT_PERMISSION_CHANGED => 'Permissions changed',
            self::EVENT_SESSION_EXPIRED => 'Session expired',
            self::EVENT_SUSPICIOUS_ACTIVITY => 'Suspicious activity detected',
        ];

        return $descriptions[$this->event_type] ?? 'Unknown event';
    }
}