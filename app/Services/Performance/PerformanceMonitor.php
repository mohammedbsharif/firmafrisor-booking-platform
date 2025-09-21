<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use App\Services\Performance\AlertManager;
use App\Services\Performance\MetricsCollector;
use App\Services\Performance\PerformanceAnalyzer;
use Carbon\Carbon;

/**
 * Central performance monitoring service for tracking system health,
 * response times, resource usage, and business metrics
 */
class PerformanceMonitor
{
    protected AlertManager $alertManager;
    protected MetricsCollector $metricsCollector;
    protected PerformanceAnalyzer $analyzer;

    // Cache keys for metrics
    const METRICS_CACHE_PREFIX = 'performance_metrics:';
    const ALERTS_CACHE_PREFIX = 'performance_alerts:';
    const THRESHOLDS_CACHE_KEY = 'performance_thresholds';

    // Default performance thresholds
    const DEFAULT_THRESHOLDS = [
        'api_response_time_p95' => 300,  // ms
        'api_response_time_p99' => 500,  // ms
        'error_rate' => 0.1,            // %
        'availability' => 99.9,          // %
        'database_query_time' => 100,    // ms
        'memory_usage' => 80,            // %
        'cpu_usage' => 70,               // %
        'queue_wait_time' => 30,         // seconds
        'booking_conversion_rate' => 15  // %
    ];

    public function __construct(
        AlertManager $alertManager,
        MetricsCollector $metricsCollector,
        PerformanceAnalyzer $analyzer
    ) {
        $this->alertManager = $alertManager;
        $this->metricsCollector = $metricsCollector;
        $this->analyzer = $analyzer;
    }

    /**
     * Record performance metrics from middleware or other sources
     */
    public function recordMetrics(array $metrics): void
    {
        try {
            // Add timestamp if not present
            if (!isset($metrics['timestamp'])) {
                $metrics['timestamp'] = now()->toISOString();
            }

            // Store in time-series format for analysis
            $this->metricsCollector->store($metrics);

            // Update real-time aggregations
            $this->updateRealTimeMetrics($metrics);

            // Check for threshold violations
            $this->checkThresholds($metrics);

            Log::debug('Performance metrics recorded', [
                'route' => $metrics['route'] ?? 'unknown',
                'response_time' => $metrics['response_time'] ?? 0,
                'memory_usage' => $metrics['memory_usage'] ?? 0
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to record performance metrics', [
                'error' => $e->getMessage(),
                'metrics' => $metrics
            ]);
        }
    }

    /**
     * Record a performance alert
     */
    public function recordAlert(string $type, array $data): void
    {
        $alert = [
            'type' => $type,
            'data' => $data,
            'timestamp' => now()->toISOString(),
            'tenant_id' => tenant('id'),
            'severity' => $this->determineAlertSeverity($type, $data)
        ];

        $this->alertManager->processAlert($alert);
    }

    /**
     * Get current system performance status
     */
    public function getSystemStatus(): array
    {
        $now = now();
        $metrics = $this->metricsCollector->getRecentMetrics(60); // Last 60 minutes

        return [
            'timestamp' => $now->toISOString(),
            'overall_health' => $this->calculateOverallHealth($metrics),
            'response_times' => $this->analyzer->calculateResponseTimeStats($metrics),
            'error_rates' => $this->analyzer->calculateErrorRates($metrics),
            'resource_usage' => $this->getResourceUsage(),
            'database_performance' => $this->getDatabasePerformance(),
            'queue_status' => $this->getQueueStatus(),
            'active_alerts' => $this->alertManager->getActiveAlerts(),
            'business_metrics' => $this->getBusinessMetrics()
        ];
    }

    /**
     * Get performance trends over time
     */
    public function getPerformanceTrends(int $hours = 24): array
    {
        $metrics = $this->metricsCollector->getMetricsRange(
            now()->subHours($hours),
            now()
        );

        return [
            'time_range' => [
                'start' => now()->subHours($hours)->toISOString(),
                'end' => now()->toISOString()
            ],
            'response_time_trend' => $this->analyzer->calculateTrend($metrics, 'response_time'),
            'memory_usage_trend' => $this->analyzer->calculateTrend($metrics, 'memory_usage'),
            'error_rate_trend' => $this->analyzer->calculateTrend($metrics, 'error_rate'),
            'throughput_trend' => $this->analyzer->calculateThroughputTrend($metrics),
            'availability_trend' => $this->analyzer->calculateAvailabilityTrend($metrics)
        ];
    }

    /**
     * Get performance report for a specific time period
     */
    public function getPerformanceReport(Carbon $startDate, Carbon $endDate): array
    {
        $metrics = $this->metricsCollector->getMetricsRange($startDate, $endDate);

        return [
            'period' => [
                'start' => $startDate->toISOString(),
                'end' => $endDate->toISOString(),
                'duration_hours' => $startDate->diffInHours($endDate)
            ],
            'summary' => [
                'total_requests' => count($metrics),
                'average_response_time' => $this->analyzer->calculateAverage($metrics, 'response_time'),
                'p95_response_time' => $this->analyzer->calculatePercentile($metrics, 'response_time', 95),
                'p99_response_time' => $this->analyzer->calculatePercentile($metrics, 'response_time', 99),
                'error_rate' => $this->analyzer->calculateErrorRate($metrics),
                'availability' => $this->analyzer->calculateAvailability($metrics)
            ],
            'peak_traffic' => $this->analyzer->findPeakTrafficPeriod($metrics),
            'slowest_endpoints' => $this->analyzer->getSlowestEndpoints($metrics),
            'most_errors' => $this->analyzer->getEndpointsWithMostErrors($metrics),
            'recommendations' => $this->generateRecommendations($metrics)
        ];
    }

    /**
     * Update performance thresholds
     */
    public function updateThresholds(array $thresholds): void
    {
        $currentThresholds = $this->getThresholds();
        $updatedThresholds = array_merge($currentThresholds, $thresholds);

        Cache::put(self::THRESHOLDS_CACHE_KEY, $updatedThresholds, now()->addDays(30));

        Log::info('Performance thresholds updated', [
            'updated_thresholds' => $thresholds,
            'current_thresholds' => $updatedThresholds
        ]);
    }

    /**
     * Get current performance thresholds
     */
    public function getThresholds(): array
    {
        return Cache::get(self::THRESHOLDS_CACHE_KEY, self::DEFAULT_THRESHOLDS);
    }

    /**
     * Record a custom business metric
     */
    public function recordBusinessMetric(string $name, float $value, array $tags = []): void
    {
        $metric = [
            'type' => 'business_metric',
            'name' => $name,
            'value' => $value,
            'tags' => $tags,
            'timestamp' => now()->toISOString(),
            'tenant_id' => tenant('id')
        ];

        $this->metricsCollector->store($metric);
    }

    /**
     * Update real-time performance metrics
     */
    protected function updateRealTimeMetrics(array $metrics): void
    {
        $minute = now()->format('Y-m-d H:i');
        $cacheKey = self::METRICS_CACHE_PREFIX . $minute;

        $currentMetrics = Cache::get($cacheKey, [
            'requests' => 0,
            'total_response_time' => 0,
            'total_memory' => 0,
            'error_count' => 0,
            'query_count' => 0
        ]);

        $currentMetrics['requests']++;
        $currentMetrics['total_response_time'] += $metrics['response_time'] ?? 0;
        $currentMetrics['total_memory'] += $metrics['memory_usage'] ?? 0;
        $currentMetrics['query_count'] += $metrics['query_count'] ?? 0;

        if (($metrics['status_code'] ?? 200) >= 400) {
            $currentMetrics['error_count']++;
        }

        Cache::put($cacheKey, $currentMetrics, now()->addMinutes(60));
    }

    /**
     * Check performance thresholds
     */
    protected function checkThresholds(array $metrics): void
    {
        $thresholds = $this->getThresholds();

        // Check response time
        if (isset($metrics['response_time']) && $metrics['response_time'] > $thresholds['api_response_time_p95']) {
            $this->recordAlert('slow_response', [
                'response_time' => $metrics['response_time'],
                'threshold' => $thresholds['api_response_time_p95'],
                'route' => $metrics['route'] ?? 'unknown'
            ]);
        }

        // Check memory usage
        if (isset($metrics['memory_usage']) && $metrics['memory_usage'] > 100) { // 100MB threshold
            $this->recordAlert('high_memory', [
                'memory_usage' => $metrics['memory_usage'],
                'route' => $metrics['route'] ?? 'unknown'
            ]);
        }
    }

    /**
     * Determine alert severity based on type and data
     */
    protected function determineAlertSeverity(string $type, array $data): string
    {
        switch ($type) {
            case 'slow_response':
                return $data['response_time'] > 2000 ? 'high' : 'medium';

            case 'high_memory':
                return $data['memory_usage'] > 200 ? 'high' : 'medium';

            case 'database_error':
            case 'queue_failure':
                return 'high';

            case 'slow_queries':
                return count($data['queries'] ?? []) > 5 ? 'high' : 'medium';

            default:
                return 'low';
        }
    }

    /**
     * Calculate overall system health score
     */
    protected function calculateOverallHealth(array $metrics): array
    {
        if (empty($metrics)) {
            return ['score' => 100, 'status' => 'healthy'];
        }

        $healthFactors = [];

        // Response time health
        $avgResponseTime = $this->analyzer->calculateAverage($metrics, 'response_time');
        $healthFactors['response_time'] = max(0, 100 - ($avgResponseTime / 10)); // 1000ms = 0% health

        // Error rate health
        $errorRate = $this->analyzer->calculateErrorRate($metrics);
        $healthFactors['error_rate'] = max(0, 100 - ($errorRate * 10)); // 10% error = 0% health

        // Memory usage health (approximate based on typical usage)
        $avgMemory = $this->analyzer->calculateAverage($metrics, 'memory_usage');
        $healthFactors['memory'] = max(0, 100 - ($avgMemory / 2)); // 200MB = 0% health

        $overallScore = array_sum($healthFactors) / count($healthFactors);

        $status = 'healthy';
        if ($overallScore < 50) {
            $status = 'critical';
        } elseif ($overallScore < 80) {
            $status = 'degraded';
        }

        return [
            'score' => round($overallScore, 1),
            'status' => $status,
            'factors' => $healthFactors
        ];
    }

    /**
     * Get current resource usage
     */
    protected function getResourceUsage(): array
    {
        return [
            'memory' => [
                'used' => round(memory_get_usage(true) / 1024 / 1024, 2),
                'peak' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                'limit' => (int)(ini_get('memory_limit') ?? '128M')
            ],
            'disk' => $this->getDiskUsage(),
            'connections' => $this->getConnectionCount()
        ];
    }

    /**
     * Get database performance metrics
     */
    protected function getDatabasePerformance(): array
    {
        // Get recent query performance from cache
        $recentQueries = Cache::get('db_performance_last_hour', []);

        return [
            'avg_query_time' => !empty($recentQueries) ? array_sum($recentQueries) / count($recentQueries) : 0,
            'slow_query_count' => count(array_filter($recentQueries, fn($time) => $time > 100)),
            'total_queries' => count($recentQueries),
            'connection_count' => $this->getConnectionCount()
        ];
    }

    /**
     * Get queue status
     */
    protected function getQueueStatus(): array
    {
        return [
            'pending_jobs' => 0, // Would integrate with actual queue system
            'failed_jobs' => 0,
            'processed_jobs_last_hour' => 0,
            'avg_processing_time' => 0
        ];
    }

    /**
     * Get business performance metrics
     */
    protected function getBusinessMetrics(): array
    {
        return [
            'bookings_last_hour' => $this->getBookingsCount(60),
            'active_users' => $this->getActiveUsersCount(),
            'conversion_rate' => $this->calculateConversionRate(),
            'revenue_last_24h' => $this->getRevenue(1440)
        ];
    }

    /**
     * Generate performance recommendations
     */
    protected function generateRecommendations(array $metrics): array
    {
        $recommendations = [];

        $avgResponseTime = $this->analyzer->calculateAverage($metrics, 'response_time');
        if ($avgResponseTime > 500) {
            $recommendations[] = [
                'type' => 'performance',
                'priority' => 'high',
                'title' => 'Optimize slow API endpoints',
                'description' => 'Average response time is above 500ms. Consider implementing caching, database optimization, or code optimization.',
                'impact' => 'high'
            ];
        }

        $errorRate = $this->analyzer->calculateErrorRate($metrics);
        if ($errorRate > 1) {
            $recommendations[] = [
                'type' => 'reliability',
                'priority' => 'high',
                'title' => 'Investigate error rate',
                'description' => 'Error rate is above 1%. Review application logs and fix recurring issues.',
                'impact' => 'high'
            ];
        }

        return $recommendations;
    }

    /**
     * Helper methods for business metrics
     */
    protected function getBookingsCount(int $minutes): int
    {
        try {
            return DB::table('bookings')
                ->where('created_at', '>=', now()->subMinutes($minutes))
                ->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    protected function getActiveUsersCount(): int
    {
        try {
            return DB::table('user_sessions')
                ->where('last_activity', '>=', now()->subMinutes(30))
                ->distinct('user_id')
                ->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    protected function calculateConversionRate(): float
    {
        try {
            $visitors = DB::table('user_sessions')
                ->where('created_at', '>=', now()->subHours(24))
                ->count();

            $bookings = $this->getBookingsCount(1440);

            return $visitors > 0 ? round(($bookings / $visitors) * 100, 2) : 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    protected function getRevenue(int $minutes): float
    {
        try {
            return (float) DB::table('bookings')
                ->where('created_at', '>=', now()->subMinutes($minutes))
                ->where('status', 'confirmed')
                ->sum('total_price');
        } catch (\Exception $e) {
            return 0;
        }
    }

    protected function getDiskUsage(): array
    {
        $bytes = disk_free_space(base_path());
        $total = disk_total_space(base_path());

        return [
            'free' => round($bytes / 1024 / 1024 / 1024, 2), // GB
            'total' => round($total / 1024 / 1024 / 1024, 2), // GB
            'used_percent' => round((($total - $bytes) / $total) * 100, 2)
        ];
    }

    protected function getConnectionCount(): int
    {
        try {
            return DB::select("SELECT count(*) as count FROM information_schema.processlist")[0]->count ?? 0;
        } catch (\Exception $e) {
            return 0;
        }
    }
}