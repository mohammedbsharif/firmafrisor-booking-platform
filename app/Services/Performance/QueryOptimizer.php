<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Carbon\Carbon;

/**
 * Database query optimization service for analyzing and optimizing
 * database performance, including query analysis, index recommendations,
 * and automatic query optimization
 */
class QueryOptimizer
{
    protected MetricsCollector $collector;

    // Query analysis thresholds
    const SLOW_QUERY_THRESHOLD = 100; // ms
    const EXCESSIVE_ROWS_THRESHOLD = 10000;
    const N_PLUS_ONE_THRESHOLD = 10; // queries per request
    const INDEX_RECOMMENDATION_SCORE = 0.7;

    public function __construct(MetricsCollector $collector)
    {
        $this->collector = $collector;
    }

    /**
     * Analyze and optimize database queries
     */
    public function optimizeQueries(): array
    {
        $results = [];

        try {
            // Analyze slow queries
            $results['slow_queries'] = $this->analyzeSlowQueries();

            // Check for N+1 queries
            $results['n_plus_one'] = $this->detectNPlusOneQueries();

            // Analyze missing indexes
            $results['missing_indexes'] = $this->analyzeMissingIndexes();

            // Optimize frequently used queries
            $results['query_optimization'] = $this->optimizeFrequentQueries();

            // Check query cache effectiveness
            $results['cache_analysis'] = $this->analyzeCacheEffectiveness();

            // Generate optimization recommendations
            $results['recommendations'] = $this->generateRecommendations();

            Log::info('Query optimization completed', $results);

        } catch (\Exception $e) {
            Log::error('Query optimization failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $results['error'] = $e->getMessage();
        }

        return $results;
    }

    /**
     * Analyze slow queries from the slow query log
     */
    protected function analyzeSlowQueries(): array
    {
        $slowQueries = [];

        try {
            // Get slow queries from performance_schema if available
            $queries = DB::select("
                SELECT
                    DIGEST_TEXT as query,
                    COUNT_STAR as execution_count,
                    AVG_TIMER_WAIT/1000000000 as avg_time_seconds,
                    MAX_TIMER_WAIT/1000000000 as max_time_seconds,
                    SUM_ROWS_EXAMINED as total_rows_examined,
                    SUM_ROWS_SENT as total_rows_sent
                FROM performance_schema.events_statements_summary_by_digest
                WHERE AVG_TIMER_WAIT/1000000000 > ?
                ORDER BY AVG_TIMER_WAIT DESC
                LIMIT 20
            ", [self::SLOW_QUERY_THRESHOLD / 1000]);

            foreach ($queries as $query) {
                $slowQueries[] = [
                    'query' => $this->sanitizeQuery($query->query),
                    'execution_count' => $query->execution_count,
                    'avg_time_ms' => round($query->avg_time_seconds * 1000, 2),
                    'max_time_ms' => round($query->max_time_seconds * 1000, 2),
                    'rows_examined' => $query->total_rows_examined,
                    'rows_sent' => $query->total_rows_sent,
                    'efficiency_ratio' => $query->total_rows_sent > 0
                        ? round($query->total_rows_sent / $query->total_rows_examined, 4)
                        : 0,
                ];
            }

        } catch (\Exception $e) {
            Log::warning('Could not analyze slow queries from performance_schema', [
                'error' => $e->getMessage()
            ]);

            // Fallback to application-level slow query detection
            $slowQueries = $this->analyzeApplicationSlowQueries();
        }

        return $slowQueries;
    }

    /**
     * Detect N+1 query patterns
     */
    protected function detectNPlusOneQueries(): array
    {
        $patterns = [];

        try {
            // Analyze recent query patterns from metrics
            $recentMetrics = $this->collector->getMetrics([
                'type' => 'request_performance',
                'since' => now()->subHours(1),
                'limit' => 1000
            ]);

            foreach ($recentMetrics as $metric) {
                if (isset($metric['query_count']) && $metric['query_count'] > self::N_PLUS_ONE_THRESHOLD) {
                    $patterns[] = [
                        'route' => $metric['route'] ?? 'unknown',
                        'query_count' => $metric['query_count'],
                        'response_time' => $metric['response_time'] ?? 0,
                        'severity' => $metric['query_count'] > 50 ? 'critical' : 'warning',
                        'detected_at' => $metric['timestamp'] ?? now()->timestamp,
                    ];
                }
            }

            // Sort by query count descending
            usort($patterns, fn($a, $b) => $b['query_count'] <=> $a['query_count']);

        } catch (\Exception $e) {
            Log::error('N+1 query detection failed', ['error' => $e->getMessage()]);
        }

        return array_slice($patterns, 0, 10); // Top 10 worst offenders
    }

    /**
     * Analyze missing indexes using EXPLAIN queries
     */
    protected function analyzeMissingIndexes(): array
    {
        $recommendations = [];

        try {
            // Get frequently executed queries
            $frequentQueries = $this->getFrequentQueries();

            foreach ($frequentQueries as $queryData) {
                $explanation = $this->explainQuery($queryData['query']);

                if ($explanation && $this->needsIndex($explanation)) {
                    $recommendations[] = [
                        'query' => $this->sanitizeQuery($queryData['query']),
                        'table' => $explanation['table'] ?? 'unknown',
                        'type' => $explanation['type'] ?? 'unknown',
                        'possible_keys' => $explanation['possible_keys'],
                        'key' => $explanation['key'],
                        'rows' => $explanation['rows'] ?? 0,
                        'extra' => $explanation['Extra'] ?? '',
                        'recommendation' => $this->generateIndexRecommendation($explanation),
                        'priority' => $this->calculateIndexPriority($explanation, $queryData),
                    ];
                }
            }

            // Sort by priority
            usort($recommendations, fn($a, $b) => $b['priority'] <=> $a['priority']);

        } catch (\Exception $e) {
            Log::error('Index analysis failed', ['error' => $e->getMessage()]);
        }

        return $recommendations;
    }

    /**
     * Optimize frequently used queries
     */
    protected function optimizeFrequentQueries(): array
    {
        $optimizations = [];

        try {
            $frequentQueries = $this->getFrequentQueries();

            foreach ($frequentQueries as $queryData) {
                $optimization = $this->analyzeQueryOptimization($queryData);

                if (!empty($optimization['suggestions'])) {
                    $optimizations[] = $optimization;
                }
            }

        } catch (\Exception $e) {
            Log::error('Query optimization analysis failed', ['error' => $e->getMessage()]);
        }

        return $optimizations;
    }

    /**
     * Analyze cache effectiveness
     */
    protected function analyzeCacheEffectiveness(): array
    {
        $analysis = [];

        try {
            // Get MySQL query cache statistics
            $cacheStats = DB::select("SHOW STATUS LIKE 'Qcache%'");
            $cacheData = collect($cacheStats)->pluck('Value', 'Variable_name');

            if ($cacheData->isNotEmpty()) {
                $hits = (int) ($cacheData['Qcache_hits'] ?? 0);
                $inserts = (int) ($cacheData['Qcache_inserts'] ?? 0);
                $totalQueries = $hits + $inserts;

                $analysis['query_cache'] = [
                    'hits' => $hits,
                    'inserts' => $inserts,
                    'hit_ratio' => $totalQueries > 0 ? round(($hits / $totalQueries) * 100, 2) : 0,
                    'free_memory' => (int) ($cacheData['Qcache_free_memory'] ?? 0),
                    'total_blocks' => (int) ($cacheData['Qcache_total_blocks'] ?? 0),
                ];
            }

            // Analyze application-level caching
            $analysis['application_cache'] = $this->analyzeApplicationCache();

        } catch (\Exception $e) {
            Log::warning('Cache analysis failed', ['error' => $e->getMessage()]);
        }

        return $analysis;
    }

    /**
     * Generate optimization recommendations
     */
    protected function generateRecommendations(): array
    {
        $recommendations = [];

        // Database configuration recommendations
        $recommendations['database_config'] = [
            'innodb_buffer_pool_size' => 'Consider increasing if memory allows (75% of available RAM)',
            'query_cache_size' => 'Enable and tune query cache for read-heavy workloads',
            'innodb_log_file_size' => 'Increase for better write performance',
            'max_connections' => 'Monitor and adjust based on concurrent usage patterns',
        ];

        // Schema optimization recommendations
        $recommendations['schema_optimization'] = [
            'table_partitioning' => 'Consider partitioning large tables (bookings, audit_logs)',
            'archive_strategy' => 'Implement archiving for old data',
            'column_indexing' => 'Review foreign key indexes and composite indexes',
            'data_types' => 'Optimize data types for storage efficiency',
        ];

        // Query optimization recommendations
        $recommendations['query_optimization'] = [
            'eager_loading' => 'Use eager loading to prevent N+1 queries',
            'select_specific' => 'Avoid SELECT * queries, specify needed columns',
            'limit_pagination' => 'Use LIMIT with pagination for large datasets',
            'where_indexing' => 'Ensure WHERE clause columns are indexed',
        ];

        // Application-level recommendations
        $recommendations['application_level'] = [
            'result_caching' => 'Cache expensive query results',
            'connection_pooling' => 'Implement connection pooling for better resource usage',
            'read_replicas' => 'Consider read replicas for read-heavy operations',
            'queue_processing' => 'Move heavy operations to background queues',
        ];

        return $recommendations;
    }

    /**
     * Get frequently executed queries
     */
    protected function getFrequentQueries(): array
    {
        try {
            return DB::select("
                SELECT
                    DIGEST_TEXT as query,
                    COUNT_STAR as execution_count,
                    AVG_TIMER_WAIT/1000000000 as avg_time_seconds,
                    SUM_TIMER_WAIT/1000000000 as total_time_seconds
                FROM performance_schema.events_statements_summary_by_digest
                WHERE COUNT_STAR > 10
                AND DIGEST_TEXT IS NOT NULL
                ORDER BY COUNT_STAR DESC
                LIMIT 20
            ");
        } catch (\Exception $e) {
            Log::warning('Could not get frequent queries', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Explain a query to analyze its execution plan
     */
    protected function explainQuery(string $query): ?array
    {
        try {
            // Clean up the query for EXPLAIN
            $cleanQuery = trim($query);
            if (empty($cleanQuery) || strpos($cleanQuery, '?') !== false) {
                return null; // Skip parameterized queries for now
            }

            $result = DB::select("EXPLAIN $cleanQuery");
            return $result[0] ? (array) $result[0] : null;

        } catch (\Exception $e) {
            Log::debug('Could not explain query', [
                'query' => substr($query, 0, 100),
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Check if a query needs an index based on EXPLAIN output
     */
    protected function needsIndex(array $explanation): bool
    {
        // Check for table scans or high row counts without proper indexes
        $type = $explanation['type'] ?? '';
        $rows = (int) ($explanation['rows'] ?? 0);
        $key = $explanation['key'] ?? null;

        return (
            $type === 'ALL' || // Full table scan
            ($type === 'index' && $rows > 1000) || // Index scan with many rows
            ($rows > self::EXCESSIVE_ROWS_THRESHOLD) || // Too many rows examined
            (is_null($key) && $rows > 100) // No key used and significant rows
        );
    }

    /**
     * Generate index recommendation based on EXPLAIN output
     */
    protected function generateIndexRecommendation(array $explanation): string
    {
        $table = $explanation['table'] ?? 'unknown_table';
        $type = $explanation['type'] ?? '';
        $extra = $explanation['Extra'] ?? '';

        if ($type === 'ALL') {
            return "CREATE INDEX idx_{$table}_performance ON {$table} (column_name); -- Add appropriate WHERE clause columns";
        }

        if (strpos($extra, 'Using filesort') !== false) {
            return "CREATE INDEX idx_{$table}_sort ON {$table} (order_by_column); -- Add ORDER BY columns";
        }

        if (strpos($extra, 'Using temporary') !== false) {
            return "CREATE INDEX idx_{$table}_group ON {$table} (group_by_column); -- Add GROUP BY columns";
        }

        return "CREATE INDEX idx_{$table}_composite ON {$table} (col1, col2); -- Create composite index";
    }

    /**
     * Calculate index priority based on query frequency and performance impact
     */
    protected function calculateIndexPriority(array $explanation, array $queryData): float
    {
        $executionCount = $queryData['execution_count'] ?? 1;
        $avgTime = $queryData['avg_time_seconds'] ?? 0;
        $rows = (int) ($explanation['rows'] ?? 0);

        // Priority = frequency * time_impact * row_impact
        $frequencyScore = min($executionCount / 1000, 1); // Normalize to 0-1
        $timeScore = min($avgTime, 1); // Normalize to 0-1
        $rowScore = min($rows / 10000, 1); // Normalize to 0-1

        return $frequencyScore * 0.4 + $timeScore * 0.4 + $rowScore * 0.2;
    }

    /**
     * Analyze individual query for optimization opportunities
     */
    protected function analyzeQueryOptimization(array $queryData): array
    {
        $suggestions = [];
        $query = $queryData['query'] ?? '';

        // Check for common anti-patterns
        if (strpos($query, 'SELECT *') !== false) {
            $suggestions[] = 'Replace SELECT * with specific column names';
        }

        if (strpos($query, 'ORDER BY') !== false && strpos($query, 'LIMIT') === false) {
            $suggestions[] = 'Consider adding LIMIT when using ORDER BY';
        }

        if (preg_match('/WHERE.*LIKE\s+[\'"]%/', $query)) {
            $suggestions[] = 'Avoid leading wildcards in LIKE queries (consider full-text search)';
        }

        if (strpos($query, 'IN (') !== false) {
            $suggestions[] = 'Consider EXISTS instead of IN for better performance';
        }

        return [
            'query' => $this->sanitizeQuery($query),
            'execution_count' => $queryData['execution_count'] ?? 0,
            'avg_time_ms' => round(($queryData['avg_time_seconds'] ?? 0) * 1000, 2),
            'suggestions' => $suggestions,
        ];
    }

    /**
     * Analyze application-level slow queries
     */
    protected function analyzeApplicationSlowQueries(): array
    {
        // Get slow queries from application metrics
        $metrics = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => now()->subHours(24),
            'limit' => 1000
        ]);

        $slowRequests = collect($metrics)
            ->filter(fn($m) => ($m['response_time'] ?? 0) > self::SLOW_QUERY_THRESHOLD)
            ->sortByDesc('response_time')
            ->take(20)
            ->values()
            ->toArray();

        return $slowRequests;
    }

    /**
     * Analyze application cache effectiveness
     */
    protected function analyzeApplicationCache(): array
    {
        // Analyze cache hit ratios for different cache types
        $cacheTypes = ['queries', 'models', 'views', 'config', 'routes'];
        $analysis = [];

        foreach ($cacheTypes as $type) {
            $hits = Cache::get("cache_hits_{$type}", 0);
            $misses = Cache::get("cache_misses_{$type}", 0);
            $total = $hits + $misses;

            $analysis[$type] = [
                'hits' => $hits,
                'misses' => $misses,
                'hit_ratio' => $total > 0 ? round(($hits / $total) * 100, 2) : 0,
            ];
        }

        return $analysis;
    }

    /**
     * Sanitize query for safe logging
     */
    protected function sanitizeQuery(string $query): string
    {
        // Remove sensitive data and normalize query
        $sanitized = preg_replace('/\s+/', ' ', trim($query));
        $sanitized = preg_replace('/[\'"][^\']*[\'"]/', "'***'", $sanitized);

        return substr($sanitized, 0, 500); // Limit length
    }
}