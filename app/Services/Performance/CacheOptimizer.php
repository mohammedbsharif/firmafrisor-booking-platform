<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * Cache optimization service for managing cache efficiency,
 * hit ratios, and cache warming strategies
 */
class CacheOptimizer
{
    // Cache optimization settings
    const CACHE_HIT_RATIO_TARGET = 85; // 85%
    const STALE_CACHE_THRESHOLD = 86400; // 24 hours
    const LARGE_VALUE_THRESHOLD = 1048576; // 1MB
    const CACHE_KEY_LENGTH_LIMIT = 250;

    protected array $cacheStores;
    protected array $criticalCaches;

    public function __construct()
    {
        $this->cacheStores = config('cache.stores', []);
        $this->criticalCaches = [
            'availability_slots',
            'service_data',
            'location_data',
            'user_permissions',
            'system_settings',
            'booking_rules'
        ];
    }

    /**
     * Clear expired cache entries
     */
    public function clearExpiredEntries(): int
    {
        $clearedCount = 0;

        try {
            foreach ($this->cacheStores as $storeName => $config) {
                $store = Cache::store($storeName);
                $storeCleared = $this->clearExpiredFromStore($store, $storeName);
                $clearedCount += $storeCleared;
            }

            Log::info('Expired cache entries cleared', [
                'total_cleared' => $clearedCount
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to clear expired cache entries', [
                'error' => $e->getMessage()
            ]);
        }

        return $clearedCount;
    }

    /**
     * Optimize cache keys (remove invalid/too long keys)
     */
    public function optimizeCacheKeys(): array
    {
        $optimizedKeys = [];

        try {
            foreach ($this->cacheStores as $storeName => $config) {
                $storeOptimizations = $this->optimizeStoreKeys($storeName);
                if (!empty($storeOptimizations)) {
                    $optimizedKeys[$storeName] = $storeOptimizations;
                }
            }

            Log::info('Cache keys optimized', [
                'stores_optimized' => count($optimizedKeys)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to optimize cache keys', [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizedKeys;
    }

    /**
     * Warm up critical caches
     */
    public function warmUpCriticalCaches(): array
    {
        $warmedCaches = [];

        try {
            foreach ($this->criticalCaches as $cacheType) {
                $warmed = $this->warmUpCache($cacheType);
                if ($warmed) {
                    $warmedCaches[] = $cacheType;
                }
            }

            Log::info('Critical caches warmed up', [
                'caches_warmed' => count($warmedCaches)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to warm up critical caches', [
                'error' => $e->getMessage()
            ]);
        }

        return $warmedCaches;
    }

    /**
     * Analyze cache hit ratios
     */
    public function analyzeCacheHitRatios(): array
    {
        $hitRatios = [];

        try {
            foreach ($this->cacheStores as $storeName => $config) {
                $ratio = $this->getStoreHitRatio($storeName);
                $hitRatios[$storeName] = $ratio;
            }

            Log::info('Cache hit ratios analyzed', [
                'average_hit_ratio' => array_sum($hitRatios) / count($hitRatios)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to analyze cache hit ratios', [
                'error' => $e->getMessage()
            ]);
        }

        return $hitRatios;
    }

    /**
     * Optimize cache size and memory usage
     */
    public function optimizeCacheSize(): array
    {
        $optimizations = [];

        try {
            foreach ($this->cacheStores as $storeName => $config) {
                $storeOptimizations = $this->optimizeStoreSize($storeName);
                if (!empty($storeOptimizations)) {
                    $optimizations[$storeName] = $storeOptimizations;
                }
            }

            Log::info('Cache size optimized', [
                'stores_optimized' => count($optimizations)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to optimize cache size', [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Get overall cache hit ratio
     */
    public function getCacheHitRatio(): float
    {
        try {
            $ratios = $this->analyzeCacheHitRatios();
            return !empty($ratios) ? array_sum($ratios) / count($ratios) : 0;

        } catch (\Exception $e) {
            Log::error('Failed to get cache hit ratio', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Get cache performance metrics
     */
    public function getCacheMetrics(): array
    {
        $metrics = [];

        try {
            foreach ($this->cacheStores as $storeName => $config) {
                $metrics[$storeName] = $this->getStoreMetrics($storeName);
            }

        } catch (\Exception $e) {
            Log::error('Failed to get cache metrics', [
                'error' => $e->getMessage()
            ]);
        }

        return $metrics;
    }

    /**
     * Implement cache partitioning strategy
     */
    public function optimizeCachePartitioning(): array
    {
        $optimizations = [];

        try {
            // Analyze cache usage patterns
            $patterns = $this->analyzeCacheUsagePatterns();

            // Suggest partitioning strategies
            foreach ($patterns as $pattern => $data) {
                if ($data['frequency'] > 1000 && $data['size'] > self::LARGE_VALUE_THRESHOLD) {
                    $optimizations[] = [
                        'pattern' => $pattern,
                        'recommendation' => 'Consider partitioning large frequently accessed cache entries',
                        'current_size' => $data['size'],
                        'frequency' => $data['frequency']
                    ];
                }
            }

        } catch (\Exception $e) {
            Log::error('Failed to optimize cache partitioning', [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Clear expired entries from a specific cache store
     */
    protected function clearExpiredFromStore($store, string $storeName): int
    {
        $clearedCount = 0;

        try {
            switch ($this->cacheStores[$storeName]['driver'] ?? 'file') {
                case 'redis':
                    $clearedCount = $this->clearExpiredFromRedis($storeName);
                    break;

                case 'file':
                    $clearedCount = $this->clearExpiredFromFile($storeName);
                    break;

                case 'database':
                    $clearedCount = $this->clearExpiredFromDatabase($storeName);
                    break;

                default:
                    // For other drivers, we can't directly clear expired entries
                    break;
            }

        } catch (\Exception $e) {
            Log::error("Failed to clear expired entries from {$storeName}", [
                'error' => $e->getMessage()
            ]);
        }

        return $clearedCount;
    }

    /**
     * Clear expired entries from Redis cache
     */
    protected function clearExpiredFromRedis(string $storeName): int
    {
        try {
            $redis = Redis::connection($storeName);

            // Redis automatically handles TTL expiration
            // We can run a manual cleanup for any remaining expired keys
            $keys = $redis->keys('*');
            $expiredCount = 0;

            foreach ($keys as $key) {
                $ttl = $redis->ttl($key);
                if ($ttl === -2) { // Key has expired but not yet removed
                    $redis->del($key);
                    $expiredCount++;
                }
            }

            return $expiredCount;

        } catch (\Exception $e) {
            Log::error("Failed to clear expired Redis cache entries", [
                'store' => $storeName,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Clear expired entries from file cache
     */
    protected function clearExpiredFromFile(string $storeName): int
    {
        try {
            $cacheDir = storage_path('framework/cache/data');
            $files = glob($cacheDir . '/*/*');
            $clearedCount = 0;

            foreach ($files as $file) {
                if (is_file($file)) {
                    $content = file_get_contents($file);
                    if ($content !== false) {
                        $data = unserialize($content);
                        if (is_array($data) && isset($data['expire_time'])) {
                            if ($data['expire_time'] < time()) {
                                unlink($file);
                                $clearedCount++;
                            }
                        }
                    }
                }
            }

            return $clearedCount;

        } catch (\Exception $e) {
            Log::error("Failed to clear expired file cache entries", [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Clear expired entries from database cache
     */
    protected function clearExpiredFromDatabase(string $storeName): int
    {
        try {
            $table = $this->cacheStores[$storeName]['table'] ?? 'cache';

            $deleted = \DB::table($table)
                ->where('expiration', '<', time())
                ->delete();

            return $deleted;

        } catch (\Exception $e) {
            Log::error("Failed to clear expired database cache entries", [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Optimize keys for a specific store
     */
    protected function optimizeStoreKeys(string $storeName): array
    {
        $optimizations = [];

        try {
            $keys = $this->getStoreKeys($storeName);

            foreach ($keys as $key) {
                // Check key length
                if (strlen($key) > self::CACHE_KEY_LENGTH_LIMIT) {
                    $optimizations[] = [
                        'type' => 'long_key',
                        'key' => $key,
                        'length' => strlen($key),
                        'recommendation' => 'Consider using shorter, hashed keys'
                    ];
                }

                // Check for problematic characters
                if (preg_match('/[^a-zA-Z0-9_:.-]/', $key)) {
                    $optimizations[] = [
                        'type' => 'invalid_characters',
                        'key' => $key,
                        'recommendation' => 'Key contains invalid characters'
                    ];
                }

                // Check for very large values
                $value = Cache::store($storeName)->get($key);
                if ($value !== null) {
                    $size = strlen(serialize($value));
                    if ($size > self::LARGE_VALUE_THRESHOLD) {
                        $optimizations[] = [
                            'type' => 'large_value',
                            'key' => $key,
                            'size' => $size,
                            'recommendation' => 'Consider compressing or splitting large cache values'
                        ];
                    }
                }
            }

        } catch (\Exception $e) {
            Log::error("Failed to optimize keys for store {$storeName}", [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Get keys from a cache store
     */
    protected function getStoreKeys(string $storeName): array
    {
        try {
            $driver = $this->cacheStores[$storeName]['driver'] ?? 'file';

            switch ($driver) {
                case 'redis':
                    $redis = Redis::connection($storeName);
                    return $redis->keys('*');

                case 'database':
                    $table = $this->cacheStores[$storeName]['table'] ?? 'cache';
                    $keys = \DB::table($table)->pluck('key')->toArray();
                    return $keys;

                case 'file':
                    // File cache keys are harder to enumerate, return empty for now
                    return [];

                default:
                    return [];
            }

        } catch (\Exception $e) {
            Log::error("Failed to get keys from store {$storeName}", [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Warm up a specific cache type
     */
    protected function warmUpCache(string $cacheType): bool
    {
        try {
            switch ($cacheType) {
                case 'availability_slots':
                    return $this->warmUpAvailabilityCache();

                case 'service_data':
                    return $this->warmUpServiceCache();

                case 'location_data':
                    return $this->warmUpLocationCache();

                case 'user_permissions':
                    return $this->warmUpPermissionsCache();

                case 'system_settings':
                    return $this->warmUpSettingsCache();

                case 'booking_rules':
                    return $this->warmUpBookingRulesCache();

                default:
                    return false;
            }

        } catch (\Exception $e) {
            Log::error("Failed to warm up {$cacheType} cache", [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get cache hit ratio for a specific store
     */
    protected function getStoreHitRatio(string $storeName): float
    {
        try {
            $driver = $this->cacheStores[$storeName]['driver'] ?? 'file';

            switch ($driver) {
                case 'redis':
                    return $this->getRedisHitRatio($storeName);

                default:
                    // For other drivers, estimate from application metrics
                    return $this->estimateHitRatio($storeName);
            }

        } catch (\Exception $e) {
            Log::error("Failed to get hit ratio for store {$storeName}", [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Get Redis cache hit ratio
     */
    protected function getRedisHitRatio(string $storeName): float
    {
        try {
            $redis = Redis::connection($storeName);
            $info = $redis->info('stats');

            $hits = $info['keyspace_hits'] ?? 0;
            $misses = $info['keyspace_misses'] ?? 0;
            $total = $hits + $misses;

            return $total > 0 ? ($hits / $total) * 100 : 0;

        } catch (\Exception $e) {
            Log::error("Failed to get Redis hit ratio", [
                'store' => $storeName,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Estimate hit ratio from application metrics
     */
    protected function estimateHitRatio(string $storeName): float
    {
        // This would integrate with application performance monitoring
        // For now, return a default estimate
        return 75.0;
    }

    /**
     * Optimize cache size for a specific store
     */
    protected function optimizeStoreSize(string $storeName): array
    {
        $optimizations = [];

        try {
            $metrics = $this->getStoreMetrics($storeName);

            // Check if cache is too large
            if ($metrics['memory_usage'] > 100 * 1024 * 1024) { // 100MB
                $optimizations[] = [
                    'type' => 'large_cache',
                    'current_size' => $metrics['memory_usage'],
                    'recommendation' => 'Consider implementing cache eviction policies'
                ];
            }

            // Check if too many keys
            if ($metrics['key_count'] > 10000) {
                $optimizations[] = [
                    'type' => 'too_many_keys',
                    'current_keys' => $metrics['key_count'],
                    'recommendation' => 'Consider using cache tagging for better organization'
                ];
            }

        } catch (\Exception $e) {
            Log::error("Failed to optimize size for store {$storeName}", [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Get metrics for a specific cache store
     */
    protected function getStoreMetrics(string $storeName): array
    {
        try {
            $driver = $this->cacheStores[$storeName]['driver'] ?? 'file';

            switch ($driver) {
                case 'redis':
                    return $this->getRedisMetrics($storeName);

                case 'database':
                    return $this->getDatabaseCacheMetrics($storeName);

                case 'file':
                    return $this->getFileCacheMetrics();

                default:
                    return [
                        'memory_usage' => 0,
                        'key_count' => 0,
                        'hit_ratio' => 0
                    ];
            }

        } catch (\Exception $e) {
            Log::error("Failed to get metrics for store {$storeName}", [
                'error' => $e->getMessage()
            ]);
            return [
                'memory_usage' => 0,
                'key_count' => 0,
                'hit_ratio' => 0
            ];
        }
    }

    /**
     * Get Redis cache metrics
     */
    protected function getRedisMetrics(string $storeName): array
    {
        try {
            $redis = Redis::connection($storeName);
            $info = $redis->info();

            return [
                'memory_usage' => $info['used_memory'] ?? 0,
                'key_count' => $redis->dbsize(),
                'hit_ratio' => $this->getRedisHitRatio($storeName),
                'evicted_keys' => $info['evicted_keys'] ?? 0,
                'expired_keys' => $info['expired_keys'] ?? 0
            ];

        } catch (\Exception $e) {
            Log::error("Failed to get Redis metrics", [
                'store' => $storeName,
                'error' => $e->getMessage()
            ]);
            return [
                'memory_usage' => 0,
                'key_count' => 0,
                'hit_ratio' => 0
            ];
        }
    }

    /**
     * Get database cache metrics
     */
    protected function getDatabaseCacheMetrics(string $storeName): array
    {
        try {
            $table = $this->cacheStores[$storeName]['table'] ?? 'cache';

            $keyCount = \DB::table($table)->count();
            $totalSize = \DB::table($table)->sum(\DB::raw('LENGTH(value)'));

            return [
                'memory_usage' => $totalSize,
                'key_count' => $keyCount,
                'hit_ratio' => $this->estimateHitRatio($storeName)
            ];

        } catch (\Exception $e) {
            Log::error("Failed to get database cache metrics", [
                'store' => $storeName,
                'error' => $e->getMessage()
            ]);
            return [
                'memory_usage' => 0,
                'key_count' => 0,
                'hit_ratio' => 0
            ];
        }
    }

    /**
     * Get file cache metrics
     */
    protected function getFileCacheMetrics(): array
    {
        try {
            $cacheDir = storage_path('framework/cache/data');
            $files = glob($cacheDir . '/*/*');
            $totalSize = 0;

            foreach ($files as $file) {
                if (is_file($file)) {
                    $totalSize += filesize($file);
                }
            }

            return [
                'memory_usage' => $totalSize,
                'key_count' => count($files),
                'hit_ratio' => $this->estimateHitRatio('file')
            ];

        } catch (\Exception $e) {
            Log::error("Failed to get file cache metrics", [
                'error' => $e->getMessage()
            ]);
            return [
                'memory_usage' => 0,
                'key_count' => 0,
                'hit_ratio' => 0
            ];
        }
    }

    /**
     * Analyze cache usage patterns
     */
    protected function analyzeCacheUsagePatterns(): array
    {
        // This would analyze actual cache access patterns
        // For now, return mock data showing the structure
        return [
            'availability_*' => [
                'frequency' => 1500,
                'size' => 2048000,
                'average_ttl' => 900
            ],
            'user_permissions_*' => [
                'frequency' => 800,
                'size' => 512000,
                'average_ttl' => 3600
            ]
        ];
    }

    /**
     * Warm up specific cache types
     */
    protected function warmUpAvailabilityCache(): bool
    {
        // Implementation would pre-load availability slots for next few days
        return true;
    }

    protected function warmUpServiceCache(): bool
    {
        // Implementation would pre-load active services
        return true;
    }

    protected function warmUpLocationCache(): bool
    {
        // Implementation would pre-load active locations
        return true;
    }

    protected function warmUpPermissionsCache(): bool
    {
        // Implementation would pre-load user permissions
        return true;
    }

    protected function warmUpSettingsCache(): bool
    {
        // Implementation would pre-load system settings
        return true;
    }

    protected function warmUpBookingRulesCache(): bool
    {
        // Implementation would pre-load booking rules
        return true;
    }
}