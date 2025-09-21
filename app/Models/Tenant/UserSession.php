<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class UserSession extends Model
{
    protected $connection = 'tenant';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'session_id',
        'device_name',
        'device_fingerprint',
        'ip_address',
        'user_agent',
        'location_data',
        'is_current',
        'last_activity',
        'expires_at',
        'created_at',
    ];

    protected $casts = [
        'location_data' => 'array',
        'is_current' => 'boolean',
        'last_activity' => 'datetime',
        'expires_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * Get the user that owns the session
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope for active sessions
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    /**
     * Scope for expired sessions
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('expires_at', '<=', now());
    }

    /**
     * Scope for current session
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    /**
     * Check if session is active
     */
    public function isActive(): bool
    {
        return $this->expires_at && $this->expires_at->isFuture();
    }

    /**
     * Check if session is expired
     */
    public function isExpired(): bool
    {
        return !$this->isActive();
    }

    /**
     * Extend session expiration
     */
    public function extend(int $minutes = null): void
    {
        $minutes = $minutes ?? config('session.lifetime', 120);
        $this->update([
            'expires_at' => now()->addMinutes($minutes),
            'last_activity' => now(),
        ]);
    }

    /**
     * Mark as current session
     */
    public function markAsCurrent(): void
    {
        // First, unmark all other sessions for this user
        self::where('user_id', $this->user_id)
            ->where('id', '!=', $this->id)
            ->update(['is_current' => false]);

        // Then mark this session as current
        $this->update(['is_current' => true]);
    }

    /**
     * Invalidate session
     */
    public function invalidate(): void
    {
        $this->update([
            'expires_at' => now(),
            'is_current' => false,
        ]);
    }

    /**
     * Get formatted device info
     */
    public function getDeviceInfoAttribute(): string
    {
        if ($this->device_name) {
            return $this->device_name;
        }

        // Parse user agent for device info
        $userAgent = $this->user_agent ?? '';

        if (str_contains($userAgent, 'Mobile')) {
            return 'Mobile Device';
        }

        if (str_contains($userAgent, 'Tablet')) {
            return 'Tablet';
        }

        return 'Desktop Computer';
    }

    /**
     * Get formatted location
     */
    public function getLocationAttribute(): string
    {
        if (!$this->location_data) {
            return 'Unknown Location';
        }

        $location = $this->location_data;
        $parts = [];

        if (isset($location['city'])) {
            $parts[] = $location['city'];
        }

        if (isset($location['country'])) {
            $parts[] = $location['country'];
        }

        return implode(', ', $parts) ?: 'Unknown Location';
    }

    /**
     * Clean up expired sessions
     */
    public static function cleanupExpired(): int
    {
        return self::expired()->delete();
    }

    /**
     * Clean up old sessions for user (keep only the most recent N)
     */
    public static function cleanupOldSessions(int $userId, int $keepCount = 10): int
    {
        $keepIds = self::where('user_id', $userId)
            ->orderBy('last_activity', 'desc')
            ->limit($keepCount)
            ->pluck('id');

        return self::where('user_id', $userId)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }
}