<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class LoginAttempt extends Model
{
    protected $connection = 'tenant';

    public $timestamps = false;

    protected $fillable = [
        'email',
        'ip_address',
        'user_agent',
        'status',
        'failure_reason',
        'two_factor_method',
        'metadata',
        'attempted_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'attempted_at' => 'datetime',
    ];

    /**
     * Scope for failed attempts
     */
    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', 'failed');
    }

    /**
     * Scope for successful attempts
     */
    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->where('status', 'success');
    }

    /**
     * Scope for blocked attempts
     */
    public function scopeBlocked(Builder $query): Builder
    {
        return $query->where('status', 'blocked');
    }

    /**
     * Scope for recent attempts
     */
    public function scopeRecent(Builder $query, int $minutes = 15): Builder
    {
        return $query->where('attempted_at', '>=', now()->subMinutes($minutes));
    }

    /**
     * Scope for attempts by email
     */
    public function scopeByEmail(Builder $query, string $email): Builder
    {
        return $query->where('email', $email);
    }

    /**
     * Scope for attempts by IP
     */
    public function scopeByIp(Builder $query, string $ip): Builder
    {
        return $query->where('ip_address', $ip);
    }

    /**
     * Create a new login attempt record
     */
    public static function recordAttempt(
        string $email,
        string $ipAddress,
        string $status,
        ?string $userAgent = null,
        ?string $failureReason = null,
        ?string $twoFactorMethod = null,
        ?array $metadata = null
    ): self {
        return self::create([
            'email' => $email,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'status' => $status,
            'failure_reason' => $failureReason,
            'two_factor_method' => $twoFactorMethod,
            'metadata' => $metadata,
            'attempted_at' => now(),
        ]);
    }

    /**
     * Count failed attempts for email in time window
     */
    public static function countFailedAttempts(string $email, int $minutes = 15): int
    {
        return self::byEmail($email)
            ->failed()
            ->recent($minutes)
            ->count();
    }

    /**
     * Count failed attempts for IP in time window
     */
    public static function countFailedAttemptsForIp(string $ip, int $minutes = 15): int
    {
        return self::byIp($ip)
            ->failed()
            ->recent($minutes)
            ->count();
    }

    /**
     * Check if email is rate limited
     */
    public static function isEmailRateLimited(string $email, int $maxAttempts = 5, int $minutes = 15): bool
    {
        return self::countFailedAttempts($email, $minutes) >= $maxAttempts;
    }

    /**
     * Check if IP is rate limited
     */
    public static function isIpRateLimited(string $ip, int $maxAttempts = 10, int $minutes = 15): bool
    {
        return self::countFailedAttemptsForIp($ip, $minutes) >= $maxAttempts;
    }

    /**
     * Get recent attempts for analysis
     */
    public static function getRecentSuspiciousAttempts(int $hours = 24): \Illuminate\Database\Eloquent\Collection
    {
        return self::where('attempted_at', '>=', now()->subHours($hours))
            ->whereIn('status', ['failed', 'blocked'])
            ->with(['metadata'])
            ->orderBy('attempted_at', 'desc')
            ->get();
    }

    /**
     * Clean up old login attempts
     */
    public static function cleanupOld(int $days = 30): int
    {
        return self::where('attempted_at', '<', now()->subDays($days))->delete();
    }

    /**
     * Get attempt statistics for monitoring
     */
    public static function getStatistics(int $hours = 24): array
    {
        $startTime = now()->subHours($hours);

        return [
            'total_attempts' => self::where('attempted_at', '>=', $startTime)->count(),
            'successful_attempts' => self::successful()->where('attempted_at', '>=', $startTime)->count(),
            'failed_attempts' => self::failed()->where('attempted_at', '>=', $startTime)->count(),
            'blocked_attempts' => self::blocked()->where('attempted_at', '>=', $startTime)->count(),
            'unique_ips' => self::where('attempted_at', '>=', $startTime)->distinct('ip_address')->count(),
            'unique_emails' => self::where('attempted_at', '>=', $startTime)->distinct('email')->count(),
        ];
    }
}