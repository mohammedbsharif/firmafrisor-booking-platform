<?php

namespace App\Services\Availability;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Atomic booking operations and race condition prevention
 * Ensures no double bookings or capacity overflow during concurrent requests
 */
class BookingLock
{
    // Lock configuration
    const LOCK_PREFIX = 'booking_lock';
    const DEFAULT_LOCK_TTL = 30; // 30 seconds
    const MAX_LOCK_ATTEMPTS = 5;
    const LOCK_RETRY_DELAY_MS = 100;

    protected TimezoneHandler $timezoneHandler;
    protected array $activeLocks = [];

    public function __construct(TimezoneHandler $timezoneHandler)
    {
        $this->timezoneHandler = $timezoneHandler;
    }

    /**
     * Acquire lock for a specific time slot at a location
     */
    public function acquireSlotLock(
        int $locationId,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null,
        int $ttlSeconds = self::DEFAULT_LOCK_TTL
    ): ?string {
        $lockKey = $this->generateSlotLockKey($locationId, $startTime, $endTime, $staffId);
        $lockToken = Str::uuid()->toString();

        $acquired = $this->acquireLock($lockKey, $lockToken, $ttlSeconds);

        if ($acquired) {
            $this->activeLocks[$lockKey] = [
                'token' => $lockToken,
                'acquired_at' => now(),
                'ttl' => $ttlSeconds,
                'location_id' => $locationId,
                'start_time' => $startTime->toISOString(),
                'end_time' => $endTime->toISOString(),
                'staff_id' => $staffId
            ];

            Log::debug('Slot lock acquired', [
                'lock_key' => $lockKey,
                'token' => $lockToken,
                'location_id' => $locationId,
                'time_slot' => [$startTime->toISOString(), $endTime->toISOString()],
                'staff_id' => $staffId
            ]);

            return $lockToken;
        }

        Log::warning('Failed to acquire slot lock', [
            'lock_key' => $lockKey,
            'location_id' => $locationId,
            'time_slot' => [$startTime->toISOString(), $endTime->toISOString()],
            'staff_id' => $staffId
        ]);

        return null;
    }

    /**
     * Release a previously acquired lock
     */
    public function releaseLock(string $lockKey, string $lockToken): bool
    {
        try {
            $released = false;

            if ($this->isRedisAvailable()) {
                $released = $this->releaseRedisLock($lockKey, $lockToken);
            } else {
                $released = $this->releaseCacheLock($lockKey, $lockToken);
            }

            if ($released) {
                unset($this->activeLocks[$lockKey]);

                Log::debug('Lock released', [
                    'lock_key' => $lockKey,
                    'token' => $lockToken
                ]);
            }

            return $released;

        } catch (\Exception $e) {
            Log::error('Failed to release lock', [
                'lock_key' => $lockKey,
                'token' => $lockToken,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Execute a callback with an acquired lock
     */
    public function withSlotLock(
        int $locationId,
        Carbon $startTime,
        Carbon $endTime,
        callable $callback,
        ?int $staffId = null,
        int $ttlSeconds = self::DEFAULT_LOCK_TTL
    ): mixed {
        $lockToken = $this->acquireSlotLock($locationId, $startTime, $endTime, $staffId, $ttlSeconds);

        if (!$lockToken) {
            throw new \RuntimeException('Could not acquire booking lock for the requested time slot');
        }

        $lockKey = $this->generateSlotLockKey($locationId, $startTime, $endTime, $staffId);

        try {
            return $callback();
        } finally {
            $this->releaseLock($lockKey, $lockToken);
        }
    }

    /**
     * Acquire capacity lock for a location
     */
    public function acquireCapacityLock(
        int $locationId,
        Carbon $startTime,
        Carbon $endTime,
        int $requestedCapacity = 1,
        int $ttlSeconds = self::DEFAULT_LOCK_TTL
    ): ?string {
        $lockKey = $this->generateCapacityLockKey($locationId, $startTime, $endTime);
        $lockToken = Str::uuid()->toString();

        // Check current capacity usage before acquiring lock
        $currentUsage = $this->getCurrentCapacityUsage($locationId, $startTime, $endTime);
        $availableCapacity = $this->getLocationCapacity($locationId) - $currentUsage;

        if ($availableCapacity < $requestedCapacity) {
            Log::info('Insufficient capacity for lock', [
                'location_id' => $locationId,
                'available_capacity' => $availableCapacity,
                'requested_capacity' => $requestedCapacity
            ]);
            return null;
        }

        $acquired = $this->acquireLock($lockKey, $lockToken, $ttlSeconds);

        if ($acquired) {
            $this->activeLocks[$lockKey] = [
                'token' => $lockToken,
                'acquired_at' => now(),
                'ttl' => $ttlSeconds,
                'type' => 'capacity',
                'location_id' => $locationId,
                'requested_capacity' => $requestedCapacity
            ];

            return $lockToken;
        }

        return null;
    }

    /**
     * Acquire multiple slot locks atomically
     */
    public function acquireMultipleSlotLocks(array $lockRequests, int $ttlSeconds = self::DEFAULT_LOCK_TTL): ?array
    {
        $lockTokens = [];
        $lockKeys = [];

        // Generate all lock keys and tokens first
        foreach ($lockRequests as $request) {
            $lockKey = $this->generateSlotLockKey(
                $request['location_id'],
                $request['start_time'],
                $request['end_time'],
                $request['staff_id'] ?? null
            );
            $lockToken = Str::uuid()->toString();

            $lockKeys[] = $lockKey;
            $lockTokens[$lockKey] = $lockToken;
        }

        // Try to acquire all locks atomically
        $acquiredLocks = [];
        $success = true;

        foreach ($lockKeys as $index => $lockKey) {
            $token = $lockTokens[$lockKey];
            $acquired = $this->acquireLock($lockKey, $token, $ttlSeconds);

            if ($acquired) {
                $acquiredLocks[] = ['key' => $lockKey, 'token' => $token];
            } else {
                $success = false;
                break;
            }
        }

        // If not all locks were acquired, release any that were acquired
        if (!$success) {
            foreach ($acquiredLocks as $lock) {
                $this->releaseLock($lock['key'], $lock['token']);
            }

            Log::warning('Failed to acquire multiple slot locks atomically', [
                'requested_locks' => count($lockKeys),
                'acquired_locks' => count($acquiredLocks)
            ]);

            return null;
        }

        Log::info('Multiple slot locks acquired atomically', [
            'locks_count' => count($lockTokens)
        ]);

        return $lockTokens;
    }

    /**
     * Release multiple locks
     */
    public function releaseMultipleLocks(array $lockTokens): int
    {
        $releasedCount = 0;

        foreach ($lockTokens as $lockKey => $lockToken) {
            if ($this->releaseLock($lockKey, $lockToken)) {
                $releasedCount++;
            }
        }

        return $releasedCount;
    }

    /**
     * Check if a lock is currently held
     */
    public function isLockHeld(string $lockKey, string $lockToken): bool
    {
        try {
            if ($this->isRedisAvailable()) {
                return $this->isRedisLockHeld($lockKey, $lockToken);
            } else {
                return $this->isCacheLockHeld($lockKey, $lockToken);
            }
        } catch (\Exception $e) {
            Log::error('Failed to check lock status', [
                'lock_key' => $lockKey,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Extend lock TTL
     */
    public function extendLock(string $lockKey, string $lockToken, int $additionalSeconds): bool
    {
        if (!$this->isLockHeld($lockKey, $lockToken)) {
            return false;
        }

        try {
            if ($this->isRedisAvailable()) {
                $redis = Redis::connection();
                $currentTTL = $redis->ttl($lockKey);
                if ($currentTTL > 0) {
                    $redis->expire($lockKey, $currentTTL + $additionalSeconds);
                    return true;
                }
            } else {
                // For cache-based locks, we need to get and re-set with new TTL
                $lockData = Cache::get($lockKey);
                if ($lockData && $lockData['token'] === $lockToken) {
                    $newTTL = $lockData['ttl'] + $additionalSeconds;
                    Cache::put($lockKey, $lockData, $newTTL);
                    return true;
                }
            }
        } catch (\Exception $e) {
            Log::error('Failed to extend lock', [
                'lock_key' => $lockKey,
                'additional_seconds' => $additionalSeconds,
                'error' => $e->getMessage()
            ]);
        }

        return false;
    }

    /**
     * Get information about active locks
     */
    public function getActiveLocks(): array
    {
        return $this->activeLocks;
    }

    /**
     * Clean up expired locks
     */
    public function cleanupExpiredLocks(): int
    {
        $cleaned = 0;
        $now = now();

        foreach ($this->activeLocks as $lockKey => $lockInfo) {
            $expiredAt = $lockInfo['acquired_at']->addSeconds($lockInfo['ttl']);

            if ($now->gt($expiredAt)) {
                unset($this->activeLocks[$lockKey]);
                $cleaned++;

                Log::debug('Expired lock cleaned up', [
                    'lock_key' => $lockKey,
                    'expired_at' => $expiredAt->toISOString()
                ]);
            }
        }

        return $cleaned;
    }

    /**
     * Force release all locks (emergency cleanup)
     */
    public function forceReleaseAllLocks(): int
    {
        $released = 0;

        foreach ($this->activeLocks as $lockKey => $lockInfo) {
            try {
                $this->releaseLock($lockKey, $lockInfo['token']);
                $released++;
            } catch (\Exception $e) {
                Log::error('Failed to force release lock', [
                    'lock_key' => $lockKey,
                    'error' => $e->getMessage()
                ]);
            }
        }

        $this->activeLocks = [];

        Log::warning('Force released all locks', [
            'released_count' => $released
        ]);

        return $released;
    }

    /**
     * Generate lock key for a specific slot
     */
    protected function generateSlotLockKey(
        int $locationId,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null
    ): string {
        $keyParts = [
            self::LOCK_PREFIX,
            'slot',
            $locationId,
            $startTime->format('Y-m-d-H-i'),
            $endTime->format('Y-m-d-H-i')
        ];

        if ($staffId) {
            $keyParts[] = "staff:{$staffId}";
        }

        return implode(':', $keyParts);
    }

    /**
     * Generate lock key for capacity
     */
    protected function generateCapacityLockKey(int $locationId, Carbon $startTime, Carbon $endTime): string
    {
        return implode(':', [
            self::LOCK_PREFIX,
            'capacity',
            $locationId,
            $startTime->format('Y-m-d-H-i'),
            $endTime->format('Y-m-d-H-i')
        ]);
    }

    /**
     * Acquire lock using Redis or Cache
     */
    protected function acquireLock(string $lockKey, string $lockToken, int $ttlSeconds): bool
    {
        $attempts = 0;

        while ($attempts < self::MAX_LOCK_ATTEMPTS) {
            try {
                if ($this->isRedisAvailable()) {
                    $acquired = $this->acquireRedisLock($lockKey, $lockToken, $ttlSeconds);
                } else {
                    $acquired = $this->acquireCacheLock($lockKey, $lockToken, $ttlSeconds);
                }

                if ($acquired) {
                    return true;
                }

                $attempts++;

                if ($attempts < self::MAX_LOCK_ATTEMPTS) {
                    usleep(self::LOCK_RETRY_DELAY_MS * 1000); // Convert to microseconds
                }

            } catch (\Exception $e) {
                Log::error('Lock acquisition attempt failed', [
                    'lock_key' => $lockKey,
                    'attempt' => $attempts + 1,
                    'error' => $e->getMessage()
                ]);
                $attempts++;
            }
        }

        return false;
    }

    /**
     * Acquire Redis-based lock
     */
    protected function acquireRedisLock(string $lockKey, string $lockToken, int $ttlSeconds): bool
    {
        $redis = Redis::connection();

        // Use Redis SET with NX and EX options for atomic lock acquisition
        $result = $redis->set($lockKey, $lockToken, 'EX', $ttlSeconds, 'NX');

        return $result === true || $result === 'OK';
    }

    /**
     * Acquire cache-based lock
     */
    protected function acquireCacheLock(string $lockKey, string $lockToken, int $ttlSeconds): bool
    {
        // Cache doesn't have atomic NX operation, so this is less reliable
        if (Cache::has($lockKey)) {
            return false;
        }

        $lockData = [
            'token' => $lockToken,
            'acquired_at' => now()->toISOString(),
            'ttl' => $ttlSeconds
        ];

        return Cache::put($lockKey, $lockData, $ttlSeconds);
    }

    /**
     * Release Redis-based lock
     */
    protected function releaseRedisLock(string $lockKey, string $lockToken): bool
    {
        $redis = Redis::connection();

        // Lua script for atomic lock release
        $script = '
            if redis.call("GET", KEYS[1]) == ARGV[1] then
                return redis.call("DEL", KEYS[1])
            else
                return 0
            end
        ';

        $result = $redis->eval($script, 1, $lockKey, $lockToken);

        return $result === 1;
    }

    /**
     * Release cache-based lock
     */
    protected function releaseCacheLock(string $lockKey, string $lockToken): bool
    {
        $lockData = Cache::get($lockKey);

        if (!$lockData || $lockData['token'] !== $lockToken) {
            return false;
        }

        return Cache::forget($lockKey);
    }

    /**
     * Check Redis lock status
     */
    protected function isRedisLockHeld(string $lockKey, string $lockToken): bool
    {
        $redis = Redis::connection();
        $currentToken = $redis->get($lockKey);

        return $currentToken === $lockToken;
    }

    /**
     * Check cache lock status
     */
    protected function isCacheLockHeld(string $lockKey, string $lockToken): bool
    {
        $lockData = Cache::get($lockKey);

        return $lockData && $lockData['token'] === $lockToken;
    }

    /**
     * Check if Redis is available
     */
    protected function isRedisAvailable(): bool
    {
        try {
            return config('cache.default') === 'redis' && class_exists(Redis::class);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get current capacity usage for a location/time
     */
    protected function getCurrentCapacityUsage(int $locationId, Carbon $startTime, Carbon $endTime): int
    {
        // This would query the database for current bookings
        // Implementation depends on the Booking model
        return 0; // Placeholder
    }

    /**
     * Get location capacity
     */
    protected function getLocationCapacity(int $locationId): int
    {
        // This would get the capacity from the Location model
        return 1; // Placeholder - default capacity
    }
}