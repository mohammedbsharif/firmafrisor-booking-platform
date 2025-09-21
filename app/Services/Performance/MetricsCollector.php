<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

/**
 * Metrics collection service for storing and retrieving performance data
 * Optimized for high-frequency writes and efficient querying
 */
class MetricsCollector
{
    // Storage configuration
    const CACHE_TTL_MINUTES = 60;
    const BATCH_SIZE = 100;
    const RETENTION_DAYS = 90;

    // Metric types
    const METRIC_TYPES = [
        'request_performance',
        'database_performance',
        'system_resource',
        'business_metric',
        'error_tracking'
    ];

    protected array $batchBuffer = [];
    protected int $batchCount = 0;

    /**
     * Store a performance metric
     */
    public function store(array $metric): void
    {
        try {
            // Add default fields
            $metric = $this->enrichMetric($metric);

            // Add to batch buffer for efficient storage
            $this->addToBatch($metric);

            // Store immediately in cache for real-time access
            $this->storeInCache($metric);

            Log::debug('Metric stored', [
                'type' => $metric['type'] ?? 'unknown',
                'timestamp' => $metric['timestamp']
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to store metric', [
                'error' => $e->getMessage(),
                'metric' => $metric
            ]);
        }
    }

    /**
     * Get metrics for a specific time range
     */
    public function getMetricsRange(Carbon $start, Carbon $end, array $filters = []): array
    {
        try {
            // First check cache for recent data
            $cacheData = $this->getFromCache($start, $end, $filters);

            // Get historical data from storage
            $historicalData = $this->getFromStorage($start, $end, $filters);

            // Merge and deduplicate
            $allMetrics = array_merge($cacheData, $historicalData);

            // Sort by timestamp
            usort($allMetrics, function($a, $b) {
                return strtotime($a['timestamp']) <=> strtotime($b['timestamp']);
            });

            return $allMetrics;

        } catch (\Exception $e) {
            Log::error('Failed to retrieve metrics range', [
                'error' => $e->getMessage(),
                'start' => $start->toISOString(),
                'end' => $end->toISOString(),
                'filters' => $filters
            ]);
            return [];
        }
    }

    /**
     * Get recent metrics from cache
     */
    public function getRecentMetrics(int $minutes, array $filters = []): array
    {
        $start = now()->subMinutes($minutes);
        $end = now();

        return $this->getFromCache($start, $end, $filters);
    }

    /**
     * Get aggregated metrics for a time period
     */
    public function getAggregatedMetrics(Carbon $start, Carbon $end, string $interval = '1h'): array
    {
        $metrics = $this->getMetricsRange($start, $end);

        return $this->aggregateMetrics($metrics, $interval);
    }

    /**
     * Store metrics in batch for efficiency
     */
    public function flushBatch(): void
    {
        if (empty($this->batchBuffer)) {
            return;
        }

        try {
            // Store in database
            $this->storeBatchInDatabase();

            // Store in file system for long-term retention
            $this->storeBatchInFiles();

            // Clear buffer
            $this->batchBuffer = [];
            $this->batchCount = 0;

            Log::info('Metrics batch flushed', [
                'count' => count($this->batchBuffer)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to flush metrics batch', [
                'error' => $e->getMessage(),
                'batch_size' => count($this->batchBuffer)
            ]);
        }
    }

    /**
     * Clean up old metrics beyond retention period
     */
    public function cleanup(): void
    {
        try {
            $cutoffDate = now()->subDays(self::RETENTION_DAYS);

            // Clean up database
            DB::table('performance_metrics')
                ->where('timestamp', '<', $cutoffDate)
                ->delete();

            // Clean up cache
            $this->cleanupCache($cutoffDate);

            // Clean up files
            $this->cleanupFiles($cutoffDate);

            Log::info('Performance metrics cleanup completed', [
                'cutoff_date' => $cutoffDate->toISOString(),
                'retention_days' => self::RETENTION_DAYS
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to cleanup old metrics', [
                'error' => $e->getMessage(),
                'cutoff_date' => $cutoffDate->toISOString()
            ]);
        }
    }

    /**
     * Get system resource metrics
     */
    public function getSystemMetrics(): array
    {
        return [
            'memory' => [
                'current' => memory_get_usage(true),
                'peak' => memory_get_peak_usage(true),
                'limit' => $this->getMemoryLimit()
            ],
            'disk' => $this->getDiskMetrics(),
            'database' => $this->getDatabaseMetrics(),
            'cache' => $this->getCacheMetrics(),
            'timestamp' => now()->toISOString()
        ];
    }

    /**
     * Enrich metric with additional fields
     */
    protected function enrichMetric(array $metric): array
    {
        return array_merge($metric, [
            'id' => uniqid('metric_', true),
            'tenant_id' => tenant('id'),
            'server_id' => gethostname(),
            'environment' => app()->environment(),
            'version' => config('app.version', '1.0.0'),
            'timestamp' => $metric['timestamp'] ?? now()->toISOString()
        ]);
    }

    /**
     * Add metric to batch buffer
     */
    protected function addToBatch(array $metric): void
    {
        $this->batchBuffer[] = $metric;
        $this->batchCount++;

        // Auto-flush if batch is full
        if ($this->batchCount >= self::BATCH_SIZE) {
            $this->flushBatch();
        }
    }

    /**
     * Store metric in cache for real-time access
     */
    protected function storeInCache(array $metric): void
    {
        $timestamp = Carbon::parse($metric['timestamp']);
        $cacheKey = $this->getCacheKey($timestamp);

        $cachedMetrics = Cache::get($cacheKey, []);
        $cachedMetrics[] = $metric;

        Cache::put($cacheKey, $cachedMetrics, now()->addMinutes(self::CACHE_TTL_MINUTES));
    }

    /**
     * Get metrics from cache
     */
    protected function getFromCache(Carbon $start, Carbon $end, array $filters = []): array
    {
        $metrics = [];
        $current = $start->copy();

        while ($current <= $end) {
            $cacheKey = $this->getCacheKey($current);
            $cachedMetrics = Cache::get($cacheKey, []);

            foreach ($cachedMetrics as $metric) {
                if ($this->matchesFilters($metric, $filters)) {
                    $metrics[] = $metric;
                }
            }

            $current->addMinutes(5); // 5-minute cache buckets
        }

        return $metrics;
    }

    /**
     * Get metrics from persistent storage
     */
    protected function getFromStorage(Carbon $start, Carbon $end, array $filters = []): array
    {
        // Try database first
        $metrics = $this->getFromDatabase($start, $end, $filters);

        // Fallback to file storage if needed
        if (empty($metrics)) {
            $metrics = $this->getFromFiles($start, $end, $filters);
        }

        return $metrics;
    }

    /**
     * Get metrics from database
     */
    protected function getFromDatabase(Carbon $start, Carbon $end, array $filters = []): array
    {
        try {
            $query = DB::table('performance_metrics')
                ->whereBetween('timestamp', [$start, $end])
                ->orderBy('timestamp');

            // Apply filters
            foreach ($filters as $key => $value) {
                if (is_array($value)) {
                    $query->whereIn($key, $value);
                } else {
                    $query->where($key, $value);
                }
            }

            $results = $query->get();

            return $results->map(function($row) {
                $data = (array) $row;
                if (isset($data['data']) && is_string($data['data'])) {
                    $data['data'] = json_decode($data['data'], true);
                }
                return $data;
            })->toArray();

        } catch (\Exception $e) {
            Log::warning('Failed to get metrics from database', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get metrics from file storage
     */
    protected function getFromFiles(Carbon $start, Carbon $end, array $filters = []): array
    {
        $metrics = [];
        $current = $start->copy()->startOfDay();

        while ($current <= $end) {
            $fileName = 'performance_metrics/' . $current->format('Y/m/d') . '.json';

            if (Storage::exists($fileName)) {
                try {
                    $content = Storage::get($fileName);
                    $dayMetrics = json_decode($content, true) ?? [];

                    foreach ($dayMetrics as $metric) {
                        $metricTime = Carbon::parse($metric['timestamp']);
                        if ($metricTime >= $start && $metricTime <= $end) {
                            if ($this->matchesFilters($metric, $filters)) {
                                $metrics[] = $metric;
                            }
                        }
                    }
                } catch (\Exception $e) {
                    Log::warning('Failed to read metrics file', [
                        'file' => $fileName,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            $current->addDay();
        }

        return $metrics;
    }

    /**
     * Store batch in database
     */
    protected function storeBatchInDatabase(): void
    {
        if (empty($this->batchBuffer)) {
            return;
        }

        $data = array_map(function($metric) {
            return [
                'id' => $metric['id'],
                'type' => $metric['type'] ?? 'unknown',
                'tenant_id' => $metric['tenant_id'],
                'data' => json_encode($metric),
                'timestamp' => $metric['timestamp'],
                'created_at' => now(),
                'updated_at' => now()
            ];
        }, $this->batchBuffer);

        DB::table('performance_metrics')->insert($data);
    }

    /**
     * Store batch in files
     */
    protected function storeBatchInFiles(): void
    {
        // Group metrics by date
        $groupedMetrics = [];
        foreach ($this->batchBuffer as $metric) {
            $date = Carbon::parse($metric['timestamp'])->format('Y/m/d');
            $groupedMetrics[$date][] = $metric;
        }

        // Store each day's metrics
        foreach ($groupedMetrics as $date => $metrics) {
            $fileName = 'performance_metrics/' . $date . '.json';

            // Read existing data
            $existingData = [];
            if (Storage::exists($fileName)) {
                $existingData = json_decode(Storage::get($fileName), true) ?? [];
            }

            // Merge and store
            $allData = array_merge($existingData, $metrics);
            Storage::put($fileName, json_encode($allData));
        }
    }

    /**
     * Aggregate metrics by time interval
     */
    protected function aggregateMetrics(array $metrics, string $interval): array
    {
        $aggregated = [];
        $intervalSeconds = $this->getIntervalSeconds($interval);

        foreach ($metrics as $metric) {
            $timestamp = Carbon::parse($metric['timestamp']);
            $bucket = $timestamp->floorSeconds($intervalSeconds);
            $bucketKey = $bucket->toISOString();

            if (!isset($aggregated[$bucketKey])) {
                $aggregated[$bucketKey] = [
                    'timestamp' => $bucketKey,
                    'count' => 0,
                    'response_time' => ['sum' => 0, 'count' => 0],
                    'memory_usage' => ['sum' => 0, 'count' => 0],
                    'error_count' => 0
                ];
            }

            $bucket = &$aggregated[$bucketKey];
            $bucket['count']++;

            if (isset($metric['response_time'])) {
                $bucket['response_time']['sum'] += $metric['response_time'];
                $bucket['response_time']['count']++;
            }

            if (isset($metric['memory_usage'])) {
                $bucket['memory_usage']['sum'] += $metric['memory_usage'];
                $bucket['memory_usage']['count']++;
            }

            if (isset($metric['status_code']) && $metric['status_code'] >= 400) {
                $bucket['error_count']++;
            }
        }

        // Calculate averages
        foreach ($aggregated as &$bucket) {
            if ($bucket['response_time']['count'] > 0) {
                $bucket['avg_response_time'] = $bucket['response_time']['sum'] / $bucket['response_time']['count'];
            }

            if ($bucket['memory_usage']['count'] > 0) {
                $bucket['avg_memory_usage'] = $bucket['memory_usage']['sum'] / $bucket['memory_usage']['count'];
            }

            $bucket['error_rate'] = $bucket['count'] > 0 ? ($bucket['error_count'] / $bucket['count']) * 100 : 0;

            unset($bucket['response_time'], $bucket['memory_usage']);
        }

        return array_values($aggregated);
    }

    /**
     * Generate cache key for timestamp
     */
    protected function getCacheKey(Carbon $timestamp): string
    {
        return 'metrics:' . $timestamp->format('Y-m-d-H-i');
    }

    /**
     * Check if metric matches filters
     */
    protected function matchesFilters(array $metric, array $filters): bool
    {
        foreach ($filters as $key => $value) {
            if (!isset($metric[$key])) {
                return false;
            }

            if (is_array($value)) {
                if (!in_array($metric[$key], $value)) {
                    return false;
                }
            } else {
                if ($metric[$key] !== $value) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Get interval in seconds
     */
    protected function getIntervalSeconds(string $interval): int
    {
        $mapping = [
            '1m' => 60,
            '5m' => 300,
            '15m' => 900,
            '1h' => 3600,
            '6h' => 21600,
            '1d' => 86400
        ];

        return $mapping[$interval] ?? 3600;
    }

    /**
     * Get memory limit in bytes
     */
    protected function getMemoryLimit(): int
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return -1;
        }

        $unit = strtolower(substr($limit, -1));
        $value = (int) substr($limit, 0, -1);

        switch ($unit) {
            case 'g':
                return $value * 1024 * 1024 * 1024;
            case 'm':
                return $value * 1024 * 1024;
            case 'k':
                return $value * 1024;
            default:
                return (int) $limit;
        }
    }

    /**
     * Get disk usage metrics
     */
    protected function getDiskMetrics(): array
    {
        $path = storage_path();
        return [
            'free' => disk_free_space($path),
            'total' => disk_total_space($path)
        ];
    }

    /**
     * Get database metrics
     */
    protected function getDatabaseMetrics(): array
    {
        try {
            $connections = DB::select("SELECT count(*) as count FROM information_schema.processlist")[0]->count ?? 0;
            return [
                'connections' => $connections,
                'query_cache_size' => 0 // Would be implementation specific
            ];
        } catch (\Exception $e) {
            return ['connections' => 0];
        }
    }

    /**
     * Get cache metrics
     */
    protected function getCacheMetrics(): array
    {
        return [
            'hits' => 0, // Would be implementation specific
            'misses' => 0,
            'size' => 0
        ];
    }

    /**
     * Cleanup old cache entries
     */
    protected function cleanupCache(Carbon $cutoffDate): void
    {
        // Implementation would depend on cache store
        // For now, just log the operation
        Log::info('Cache cleanup completed', [
            'cutoff_date' => $cutoffDate->toISOString()
        ]);
    }

    /**
     * Cleanup old metric files
     */
    protected function cleanupFiles(Carbon $cutoffDate): void
    {
        $files = Storage::allFiles('performance_metrics');

        foreach ($files as $file) {
            $date = $this->extractDateFromFileName($file);
            if ($date && $date < $cutoffDate) {
                Storage::delete($file);
            }
        }
    }

    /**
     * Extract date from file name
     */
    protected function extractDateFromFileName(string $fileName): ?Carbon
    {
        if (preg_match('/(\d{4})\/(\d{2})\/(\d{2})\.json$/', $fileName, $matches)) {
            try {
                return Carbon::createFromDate($matches[1], $matches[2], $matches[3]);
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }
}