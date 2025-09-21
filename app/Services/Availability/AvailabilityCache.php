<?php

namespace App\Services\Availability;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * High-performance caching layer for availability data
 * Optimized for sub-second response times with intelligent cache invalidation
 */
class AvailabilityCache
{
    // Cache prefixes
    const AVAILABILITY_PREFIX = 'availability';
    const SLOT_PREFIX = 'slots';
    const CAPACITY_PREFIX = 'capacity';
    const SCHEDULE_PREFIX = 'schedule';

    // Cache TTL values (in seconds)
    const SHORT_TTL = 300;    // 5 minutes
    const MEDIUM_TTL = 900;   // 15 minutes
    const LONG_TTL = 3600;    // 1 hour
    const DAILY_TTL = 86400;  // 24 hours

    // Cache statistics tracking
    private array $stats = [
        'hits' => 0,
        'misses' => 0,
        'puts' => 0,
        'invalidations' => 0
    ];

    /**
     * Generate cache key for availability slots
     */
    public function generateCacheKey(
        int $serviceId,
        int $locationId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $staffId = null,
        array $options = []
    ): string {
        $keyParts = [
            self::AVAILABILITY_PREFIX,
            $serviceId,
            $locationId,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d')
        ];

        if ($staffId) {
            $keyParts[] = "staff:{$staffId}";
        }

        if (!empty($options)) {
            $keyParts[] = 'opts:' . md5(serialize($options));
        }

        return implode(':', $keyParts);
    }

    /**
     * Generate cache key for slot generation
     */
    public function generateSlotCacheKey(
        int $serviceId,
        int $locationId,
        Carbon $date,
        array $options = []
    ): string {
        $keyParts = [
            self::SLOT_PREFIX,
            $serviceId,
            $locationId,
            $date->format('Y-m-d')
        ];

        if (!empty($options)) {
            $keyParts[] = md5(serialize($options));
        }

        return implode(':', $keyParts);
    }

    /**
     * Generate cache key for capacity data
     */
    public function generateCapacityCacheKey(
        int $locationId,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null
    ): string {
        $keyParts = [
            self::CAPACITY_PREFIX,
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
     * Generate cache key for schedule data
     */
    public function generateScheduleCacheKey(int $locationId, Carbon $date): string
    {
        return implode(':', [
            self::SCHEDULE_PREFIX,
            $locationId,
            $date->format('Y-m-d')
        ]);
    }

    /**
     * Get cached data with statistics tracking
     */
    public function get(string $key): mixed
    {
        $value = Cache::get($key);

        if ($value !== null) {
            $this->stats['hits']++;
            Log::debug('Cache hit', ['key' => $key]);
        } else {
            $this->stats['misses']++;
            Log::debug('Cache miss', ['key' => $key]);
        }

        return $value;
    }

    /**
     * Store data in cache with appropriate TTL
     */
    public function put(string $key, mixed $value, int $ttlMinutes = null): bool
    {
        $ttl = $ttlMinutes ? $ttlMinutes * 60 : $this->determineTTL($key);

        $result = Cache::put($key, $value, $ttl);

        if ($result) {
            $this->stats['puts']++;
            Log::debug('Cache put', [
                'key' => $key,
                'ttl_seconds' => $ttl,
                'size_bytes' => strlen(serialize($value))
            ]);
        }

        return $result;
    }

    /**
     * Store data with tags for easier invalidation
     */
    public function putWithTags(string $key, mixed $value, array $tags, int $ttlMinutes = null): bool
    {
        $ttl = $ttlMinutes ? $ttlMinutes * 60 : $this->determineTTL($key);

        try {
            // Use Redis for tag-based caching if available
            if ($this->isRedisAvailable()) {
                return $this->putWithRediseTags($key, $value, $tags, $ttl);
            }

            // Fallback to regular cache without tags
            return $this->put($key, $value, $ttlMinutes);

        } catch (\Exception $e) {
            Log::error('Failed to cache with tags', [
                'key' => $key,
                'tags' => $tags,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Remember (get or set) pattern with caching
     */
    public function remember(string $key, callable $callback, int $ttlMinutes = null): mixed
    {
        $value = $this->get($key);

        if ($value !== null) {
            return $value;
        }

        $value = $callback();
        $this->put($key, $value, $ttlMinutes);

        return $value;
    }

    /**
     * Remember with tags
     */
    public function rememberWithTags(string $key, array $tags, callable $callback, int $ttlMinutes = null): mixed
    {
        $value = $this->get($key);

        if ($value !== null) {
            return $value;
        }

        $value = $callback();
        $this->putWithTags($key, $value, $tags, $ttlMinutes);

        return $value;
    }

    /**
     * Clear specific cache entry
     */
    public function forget(string $key): bool
    {
        $result = Cache::forget($key);

        if ($result) {
            $this->stats['invalidations']++;
            Log::debug('Cache invalidated', ['key' => $key]);
        }

        return $result;
    }

    /**
     * Clear cache by pattern
     */
    public function forgetByPattern(string $pattern): int
    {
        $cleared = 0;

        try {
            if ($this->isRedisAvailable()) {
                $cleared = $this->clearRedisPattern($pattern);
            } else {
                // For file-based cache, we'd need to scan files
                Log::warning('Pattern-based cache clearing not supported for file cache');
            }

            $this->stats['invalidations'] += $cleared;

        } catch (\Exception $e) {
            Log::error('Failed to clear cache by pattern', [
                'pattern' => $pattern,
                'error' => $e->getMessage()
            ]);
        }

        return $cleared;
    }

    /**
     * Clear availability cache for a specific location
     */
    public function clearLocationCache(int $locationId): int
    {
        $patterns = [
            self::AVAILABILITY_PREFIX . ":*:{$locationId}:*",
            self::SLOT_PREFIX . ":*:{$locationId}:*",
            self::CAPACITY_PREFIX . ":{$locationId}:*",
            self::SCHEDULE_PREFIX . ":{$locationId}:*"
        ];

        $totalCleared = 0;
        foreach ($patterns as $pattern) {
            $totalCleared += $this->forgetByPattern($pattern);
        }

        Log::info('Location cache cleared', [
            'location_id' => $locationId,
            'patterns_cleared' => count($patterns),
            'keys_cleared' => $totalCleared
        ]);

        return $totalCleared;
    }

    /**
     * Clear availability cache for a specific service
     */
    public function clearServiceCache(int $serviceId): int
    {
        $patterns = [
            self::AVAILABILITY_PREFIX . ":{$serviceId}:*",
            self::SLOT_PREFIX . ":{$serviceId}:*"
        ];

        $totalCleared = 0;
        foreach ($patterns as $pattern) {
            $totalCleared += $this->forgetByPattern($pattern);
        }

        Log::info('Service cache cleared', [
            'service_id' => $serviceId,
            'patterns_cleared' => count($patterns),
            'keys_cleared' => $totalCleared
        ]);

        return $totalCleared;
    }

    /**
     * Clear cache for a specific date range
     */
    public function clearDateRangeCache(Carbon $startDate, Carbon $endDate): int
    {
        $totalCleared = 0;
        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $dateString = $currentDate->format('Y-m-d');
            $patterns = [
                self::AVAILABILITY_PREFIX . ":*:*:{$dateString}:*",
                self::SLOT_PREFIX . ":*:*:{$dateString}",
                self::CAPACITY_PREFIX . ":*:{$dateString}-*",
                self::SCHEDULE_PREFIX . ":*:{$dateString}"
            ];

            foreach ($patterns as $pattern) {
                $totalCleared += $this->forgetByPattern($pattern);
            }

            $currentDate->addDay();
        }

        Log::info('Date range cache cleared', [
            'date_range' => [$startDate->toDateString(), $endDate->toDateString()],
            'keys_cleared' => $totalCleared
        ]);

        return $totalCleared;
    }

    /**
     * Warm up cache for popular availability queries
     */
    public function warmUpCache(array $locations, array $services, int $daysAhead = 7): void
    {
        $startDate = Carbon::now();
        $endDate = $startDate->copy()->addDays($daysAhead);

        Log::info('Starting cache warmup', [
            'locations' => count($locations),
            'services' => count($services),
            'date_range' => [$startDate->toDateString(), $endDate->toDateString()]
        ]);

        $warmedKeys = 0;

        foreach ($locations as $location) {
            foreach ($services as $service) {
                try {
                    // Pre-generate cache keys for common queries
                    $key = $this->generateCacheKey(
                        $service['id'],
                        $location['id'],
                        $startDate,
                        $endDate
                    );

                    // Only warm if not already cached
                    if ($this->get($key) === null) {
                        // This would trigger the actual availability calculation
                        // The AvailabilityEngine would handle the caching
                        $warmedKeys++;
                    }

                } catch (\Exception $e) {
                    Log::warning('Cache warmup failed for location/service', [
                        'location_id' => $location['id'],
                        'service_id' => $service['id'],
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }

        Log::info('Cache warmup completed', [
            'keys_warmed' => $warmedKeys
        ]);
    }

    /**
     * Get cache statistics
     */
    public function getStats(): array
    {
        $cacheInfo = [
            'driver' => config('cache.default'),
            'redis_available' => $this->isRedisAvailable()
        ];

        if ($this->isRedisAvailable()) {
            try {
                $redis = Redis::connection();
                $info = $redis->info('memory');
                $cacheInfo['redis_memory_usage'] = $info['used_memory_human'] ?? 'unknown';
                $cacheInfo['redis_memory_peak'] = $info['used_memory_peak_human'] ?? 'unknown';
            } catch (\Exception $e) {
                $cacheInfo['redis_error'] = $e->getMessage();
            }
        }

        return array_merge($this->stats, $cacheInfo, [
            'hit_rate' => $this->calculateHitRate(),
            'timestamp' => now()->toISOString()
        ]);
    }

    /**
     * Reset cache statistics
     */
    public function resetStats(): void
    {
        $this->stats = [
            'hits' => 0,
            'misses' => 0,
            'puts' => 0,
            'invalidations' => 0
        ];
    }

    /**
     * Determine appropriate TTL based on cache key
     */
    protected function determineTTL(string $key): int
    {
        if (str_contains($key, self::CAPACITY_PREFIX)) {
            return self::SHORT_TTL; // Capacity changes frequently
        }

        if (str_contains($key, self::SLOT_PREFIX)) {
            return self::MEDIUM_TTL; // Slots change moderately
        }

        if (str_contains($key, self::SCHEDULE_PREFIX)) {
            return self::LONG_TTL; // Schedules change rarely
        }

        return self::MEDIUM_TTL; // Default TTL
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
     * Store data with Redis tags
     */
    protected function putWithRediseTags(string $key, mixed $value, array $tags, int $ttl): bool
    {
        try {
            $redis = Redis::connection();

            // Store the actual data
            $redis->setex($key, $ttl, serialize($value));

            // Store tag associations
            foreach ($tags as $tag) {
                $redis->sadd("tag:{$tag}", $key);
                $redis->expire("tag:{$tag}", $ttl + 3600); // Tags live longer than data
            }

            return true;

        } catch (\Exception $e) {
            Log::error('Redis tagged cache operation failed', [
                'key' => $key,
                'tags' => $tags,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Clear Redis keys by pattern
     */
    protected function clearRedisPattern(string $pattern): int
    {
        try {
            $redis = Redis::connection();
            $keys = $redis->keys($pattern);

            if (empty($keys)) {
                return 0;
            }

            $redis->del($keys);
            return count($keys);

        } catch (\Exception $e) {
            Log::error('Redis pattern clearing failed', [
                'pattern' => $pattern,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Calculate cache hit rate
     */
    protected function calculateHitRate(): float
    {
        $total = $this->stats['hits'] + $this->stats['misses'];

        if ($total === 0) {
            return 0.0;
        }

        return round(($this->stats['hits'] / $total) * 100, 2);
    }

    /**
     * Get cache key information for debugging
     */
    public function analyzeCacheKey(string $key): array
    {
        $parts = explode(':', $key);
        $analysis = [
            'full_key' => $key,
            'prefix' => $parts[0] ?? 'unknown',
            'parts_count' => count($parts),
            'estimated_ttl' => $this->determineTTL($key),
            'exists' => Cache::has($key)
        ];

        // Analyze specific key types
        switch ($parts[0] ?? '') {
            case self::AVAILABILITY_PREFIX:
                $analysis['service_id'] = $parts[1] ?? null;
                $analysis['location_id'] = $parts[2] ?? null;
                $analysis['start_date'] = $parts[3] ?? null;
                $analysis['end_date'] = $parts[4] ?? null;
                break;

            case self::SLOT_PREFIX:
                $analysis['service_id'] = $parts[1] ?? null;
                $analysis['location_id'] = $parts[2] ?? null;
                $analysis['date'] = $parts[3] ?? null;
                break;

            case self::CAPACITY_PREFIX:
                $analysis['location_id'] = $parts[1] ?? null;
                $analysis['start_time'] = $parts[2] ?? null;
                $analysis['end_time'] = $parts[3] ?? null;
                break;

            case self::SCHEDULE_PREFIX:
                $analysis['location_id'] = $parts[1] ?? null;
                $analysis['date'] = $parts[2] ?? null;
                break;
        }

        return $analysis;
    }
}