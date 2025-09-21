<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Carbon\Carbon;

/**
 * Performance dashboard service for real-time metrics visualization,
 * historical analysis, and performance reporting
 */
class PerformanceDashboard
{
    protected MetricsCollector $collector;
    protected PerformanceAnalyzer $analyzer;

    // Dashboard refresh intervals
    const REALTIME_REFRESH_SECONDS = 30;
    const HOURLY_REFRESH_SECONDS = 3600;
    const DAILY_REFRESH_SECONDS = 86400;

    public function __construct(
        MetricsCollector $collector,
        PerformanceAnalyzer $analyzer
    ) {
        $this->collector = $collector;
        $this->analyzer = $analyzer;
    }

    /**
     * Get real-time dashboard data
     */
    public function getRealtimeDashboard(): array
    {
        $cacheKey = 'performance_dashboard_realtime';

        return Cache::remember($cacheKey, self::REALTIME_REFRESH_SECONDS, function () {
            return [
                'system_health' => $this->getSystemHealth(),
                'current_metrics' => $this->getCurrentMetrics(),
                'active_alerts' => $this->getActiveAlerts(),
                'top_slow_endpoints' => $this->getTopSlowEndpoints(),
                'error_summary' => $this->getErrorSummary(),
                'capacity_status' => $this->getCapacityStatus(),
                'web_vitals' => $this->getWebVitals(),
                'last_updated' => now()->toISOString(),
            ];
        });
    }

    /**
     * Get historical performance trends
     */
    public function getHistoricalTrends(string $period = '24h'): array
    {
        $cacheKey = "performance_trends_{$period}";

        return Cache::remember($cacheKey, self::HOURLY_REFRESH_SECONDS, function () use ($period) {
            $timeRange = $this->parseTimePeriod($period);

            return [
                'response_time_trend' => $this->getResponseTimeTrend($timeRange),
                'error_rate_trend' => $this->getErrorRateTrend($timeRange),
                'throughput_trend' => $this->getThroughputTrend($timeRange),
                'database_performance_trend' => $this->getDatabasePerformanceTrend($timeRange),
                'memory_usage_trend' => $this->getMemoryUsageTrend($timeRange),
                'business_metrics_trend' => $this->getBusinessMetricsTrend($timeRange),
                'period' => $period,
                'generated_at' => now()->toISOString(),
            ];
        });
    }

    /**
     * Get comprehensive performance report
     */
    public function getPerformanceReport(string $period = '7d'): array
    {
        $cacheKey = "performance_report_{$period}";

        return Cache::remember($cacheKey, self::DAILY_REFRESH_SECONDS, function () use ($period) {
            $timeRange = $this->parseTimePeriod($period);

            return [
                'executive_summary' => $this->getExecutiveSummary($timeRange),
                'performance_metrics' => $this->getDetailedMetrics($timeRange),
                'sla_compliance' => $this->getSLACompliance($timeRange),
                'capacity_analysis' => $this->getCapacityAnalysis($timeRange),
                'optimization_opportunities' => $this->getOptimizationOpportunities($timeRange),
                'recommendations' => $this->getRecommendations($timeRange),
                'comparative_analysis' => $this->getComparativeAnalysis($timeRange),
                'report_period' => $period,
                'generated_at' => now()->toISOString(),
            ];
        });
    }

    /**
     * Get system health overview
     */
    protected function getSystemHealth(): array
    {
        $health = [
            'overall_status' => 'healthy',
            'score' => 100,
            'components' => [],
        ];

        // API health
        $apiMetrics = $this->getRecentMetrics('request_performance', 5);
        $avgResponseTime = $apiMetrics->avg('response_time') ?? 0;
        $errorRate = $this->calculateErrorRate($apiMetrics);

        $health['components']['api'] = [
            'status' => $avgResponseTime < 300 && $errorRate < 1 ? 'healthy' : 'degraded',
            'avg_response_time' => round($avgResponseTime, 2),
            'error_rate' => round($errorRate, 2),
        ];

        // Database health
        $dbMetrics = $this->getRecentMetrics('database_performance', 5);
        $avgQueryTime = $dbMetrics->avg('query_time') ?? 0;

        $health['components']['database'] = [
            'status' => $avgQueryTime < 100 ? 'healthy' : 'degraded',
            'avg_query_time' => round($avgQueryTime, 2),
            'connection_count' => $this->getCurrentConnectionCount(),
        ];

        // Memory health
        $memoryUsage = $this->getCurrentMemoryUsage();
        $health['components']['memory'] = [
            'status' => $memoryUsage < 80 ? 'healthy' : 'warning',
            'usage_percentage' => $memoryUsage,
        ];

        // Calculate overall score
        $componentScores = [];
        foreach ($health['components'] as $component) {
            switch ($component['status']) {
                case 'healthy':
                    $componentScores[] = 100;
                    break;
                case 'warning':
                    $componentScores[] = 70;
                    break;
                case 'degraded':
                    $componentScores[] = 40;
                    break;
                default:
                    $componentScores[] = 0;
            }
        }

        $health['score'] = !empty($componentScores) ? round(array_sum($componentScores) / count($componentScores)) : 100;
        $health['overall_status'] = $this->determineOverallStatus($health['score']);

        return $health;
    }

    /**
     * Get current performance metrics
     */
    protected function getCurrentMetrics(): array
    {
        $now = now();
        $fiveMinutesAgo = $now->copy()->subMinutes(5);

        $recentRequests = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => $fiveMinutesAgo,
        ]);

        if (empty($recentRequests)) {
            return [
                'requests_per_minute' => 0,
                'avg_response_time' => 0,
                'p95_response_time' => 0,
                'error_rate' => 0,
                'active_users' => 0,
            ];
        }

        $requests = collect($recentRequests);

        return [
            'requests_per_minute' => round($requests->count() / 5, 2),
            'avg_response_time' => round($requests->avg('response_time'), 2),
            'p95_response_time' => round($this->calculatePercentile($requests->pluck('response_time'), 95), 2),
            'error_rate' => round($this->calculateErrorRate($requests), 2),
            'active_users' => $requests->unique('session_id')->count(),
        ];
    }

    /**
     * Get active performance alerts
     */
    protected function getActiveAlerts(): array
    {
        return Cache::get('active_performance_alerts', []);
    }

    /**
     * Get top slow endpoints
     */
    protected function getTopSlowEndpoints(int $limit = 5): array
    {
        $recentMetrics = $this->getRecentMetrics('request_performance', 60);

        return $recentMetrics
            ->groupBy('route')
            ->map(function ($group) {
                return [
                    'route' => $group->first()['route'] ?? 'unknown',
                    'avg_response_time' => round($group->avg('response_time'), 2),
                    'request_count' => $group->count(),
                    'error_count' => $group->where('status_code', '>=', 400)->count(),
                ];
            })
            ->sortByDesc('avg_response_time')
            ->take($limit)
            ->values()
            ->toArray();
    }

    /**
     * Get error summary
     */
    protected function getErrorSummary(): array
    {
        $recentMetrics = $this->getRecentMetrics('request_performance', 60);

        $errors = $recentMetrics->where('status_code', '>=', 400);

        $errorsByCode = $errors->groupBy('status_code')->map(function ($group) {
            return $group->count();
        });

        $errorsByRoute = $errors->groupBy('route')->map(function ($group) {
            return $group->count();
        })->sortDesc()->take(5);

        return [
            'total_errors' => $errors->count(),
            'error_rate' => $recentMetrics->count() > 0
                ? round(($errors->count() / $recentMetrics->count()) * 100, 2)
                : 0,
            'errors_by_code' => $errorsByCode->toArray(),
            'top_error_routes' => $errorsByRoute->toArray(),
        ];
    }

    /**
     * Get capacity status
     */
    protected function getCapacityStatus(): array
    {
        $currentLoad = $this->getCurrentMetrics()['requests_per_minute'] ?? 0;
        $maxCapacity = config('performance.targets.api.throughput', 1000);

        return [
            'current_load' => $currentLoad,
            'max_capacity' => $maxCapacity,
            'utilization_percentage' => $maxCapacity > 0 ? round(($currentLoad / $maxCapacity) * 100, 2) : 0,
            'status' => $this->getCapacityStatusLevel($currentLoad, $maxCapacity),
        ];
    }

    /**
     * Get Web Vitals metrics
     */
    protected function getWebVitals(): array
    {
        $recentVitals = $this->getRecentMetrics('web_vitals_approximation', 60);

        if ($recentVitals->isEmpty()) {
            return [
                'fcp' => null,
                'lcp' => null,
                'fid' => null,
                'cls' => null,
                'status' => 'no_data',
            ];
        }

        return [
            'fcp' => round($recentVitals->avg('first_contentful_paint') ?? 0, 2),
            'lcp' => round($recentVitals->avg('largest_contentful_paint') ?? 0, 2),
            'fid' => round($recentVitals->avg('response_time') ?? 0, 2), // Approximation
            'cls' => round($recentVitals->avg('cumulative_layout_shift') ?? 0, 3),
            'status' => 'measured',
        ];
    }

    /**
     * Get response time trend
     */
    protected function getResponseTimeTrend(array $timeRange): array
    {
        $metrics = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        return $this->aggregateMetricsByTime(
            collect($metrics),
            'response_time',
            $timeRange['interval']
        );
    }

    /**
     * Get error rate trend
     */
    protected function getErrorRateTrend(array $timeRange): array
    {
        $metrics = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        $grouped = collect($metrics)->groupBy(function ($metric) use ($timeRange) {
            return $this->roundToInterval($metric['timestamp'], $timeRange['interval']);
        });

        return $grouped->map(function ($group) {
            $total = $group->count();
            $errors = $group->where('status_code', '>=', 400)->count();
            return $total > 0 ? round(($errors / $total) * 100, 2) : 0;
        })->toArray();
    }

    /**
     * Get throughput trend
     */
    protected function getThroughputTrend(array $timeRange): array
    {
        $metrics = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        $grouped = collect($metrics)->groupBy(function ($metric) use ($timeRange) {
            return $this->roundToInterval($metric['timestamp'], $timeRange['interval']);
        });

        return $grouped->map(function ($group) use ($timeRange) {
            return round($group->count() / ($timeRange['interval'] / 60), 2); // requests per minute
        })->toArray();
    }

    /**
     * Get database performance trend
     */
    protected function getDatabasePerformanceTrend(array $timeRange): array
    {
        $metrics = $this->collector->getMetrics([
            'type' => 'database_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        return $this->aggregateMetricsByTime(
            collect($metrics),
            'query_time',
            $timeRange['interval']
        );
    }

    /**
     * Get memory usage trend
     */
    protected function getMemoryUsageTrend(array $timeRange): array
    {
        $metrics = $this->collector->getMetrics([
            'type' => 'system_resource',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        return $this->aggregateMetricsByTime(
            collect($metrics),
            'memory_usage',
            $timeRange['interval']
        );
    }

    /**
     * Get business metrics trend
     */
    protected function getBusinessMetricsTrend(array $timeRange): array
    {
        $bookingMetrics = $this->collector->getMetrics([
            'type' => 'booking_creation_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        $availabilityMetrics = $this->collector->getMetrics([
            'type' => 'availability_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        return [
            'booking_creation_time' => $this->aggregateMetricsByTime(
                collect($bookingMetrics),
                'creation_time',
                $timeRange['interval']
            ),
            'availability_generation_time' => $this->aggregateMetricsByTime(
                collect($availabilityMetrics),
                'generation_time',
                $timeRange['interval']
            ),
        ];
    }

    /**
     * Get executive summary
     */
    protected function getExecutiveSummary(array $timeRange): array
    {
        $metrics = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        $requests = collect($metrics);

        $summary = [
            'total_requests' => $requests->count(),
            'avg_response_time' => round($requests->avg('response_time'), 2),
            'p95_response_time' => round($this->calculatePercentile($requests->pluck('response_time'), 95), 2),
            'error_rate' => round($this->calculateErrorRate($requests), 2),
            'uptime_percentage' => $this->calculateUptime($timeRange),
            'performance_score' => $this->calculatePerformanceScore($requests),
        ];

        $summary['sla_compliance'] = [
            'response_time' => $summary['p95_response_time'] <= config('performance.targets.api.p95_response_time'),
            'error_rate' => $summary['error_rate'] <= config('performance.targets.api.error_rate'),
            'availability' => $summary['uptime_percentage'] >= config('performance.targets.api.availability'),
        ];

        return $summary;
    }

    /**
     * Helper methods
     */
    protected function parseTimePeriod(string $period): array
    {
        $now = now();

        switch ($period) {
            case '1h':
                return [
                    'start' => $now->copy()->subHour(),
                    'end' => $now,
                    'interval' => 300, // 5 minutes
                ];
            case '24h':
                return [
                    'start' => $now->copy()->subDay(),
                    'end' => $now,
                    'interval' => 3600, // 1 hour
                ];
            case '7d':
                return [
                    'start' => $now->copy()->subWeek(),
                    'end' => $now,
                    'interval' => 86400, // 1 day
                ];
            case '30d':
                return [
                    'start' => $now->copy()->subMonth(),
                    'end' => $now,
                    'interval' => 86400, // 1 day
                ];
            default:
                return [
                    'start' => $now->copy()->subDay(),
                    'end' => $now,
                    'interval' => 3600,
                ];
        }
    }

    protected function getRecentMetrics(string $type, int $minutes): Collection
    {
        $metrics = $this->collector->getMetrics([
            'type' => $type,
            'since' => now()->subMinutes($minutes),
        ]);

        return collect($metrics);
    }

    protected function calculateErrorRate(Collection $requests): float
    {
        if ($requests->isEmpty()) return 0;

        $errors = $requests->where('status_code', '>=', 400)->count();
        return ($errors / $requests->count()) * 100;
    }

    protected function calculatePercentile(Collection $values, int $percentile): float
    {
        $sorted = $values->filter()->sort()->values();
        if ($sorted->isEmpty()) return 0;

        $index = ceil($sorted->count() * ($percentile / 100)) - 1;
        return $sorted->get($index, 0);
    }

    protected function getCurrentConnectionCount(): int
    {
        try {
            $result = DB::select("SHOW STATUS LIKE 'Threads_connected'");
            return (int) ($result[0]->Value ?? 0);
        } catch (\Exception $e) {
            return 0;
        }
    }

    protected function getCurrentMemoryUsage(): float
    {
        $memoryLimit = $this->getMemoryLimitBytes();
        $currentUsage = memory_get_usage(true);

        return $memoryLimit > 0 ? round(($currentUsage / $memoryLimit) * 100, 2) : 0;
    }

    protected function getMemoryLimitBytes(): int
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') return 512 * 1024 * 1024; // 512MB default

        $value = (int) $limit;
        $unit = strtoupper(substr($limit, -1));

        switch ($unit) {
            case 'G': return $value * 1024 * 1024 * 1024;
            case 'M': return $value * 1024 * 1024;
            case 'K': return $value * 1024;
            default: return $value;
        }
    }

    protected function determineOverallStatus(int $score): string
    {
        if ($score >= 90) return 'healthy';
        if ($score >= 70) return 'warning';
        if ($score >= 40) return 'degraded';
        return 'critical';
    }

    protected function getCapacityStatusLevel(float $currentLoad, float $maxCapacity): string
    {
        $utilization = $maxCapacity > 0 ? ($currentLoad / $maxCapacity) * 100 : 0;

        if ($utilization < 60) return 'optimal';
        if ($utilization < 80) return 'moderate';
        if ($utilization < 95) return 'high';
        return 'critical';
    }

    protected function aggregateMetricsByTime(Collection $metrics, string $field, int $interval): array
    {
        $grouped = $metrics->groupBy(function ($metric) use ($interval) {
            return $this->roundToInterval($metric['timestamp'], $interval);
        });

        return $grouped->map(function ($group) use ($field) {
            return round($group->avg($field), 2);
        })->toArray();
    }

    protected function roundToInterval(int $timestamp, int $interval): int
    {
        return floor($timestamp / $interval) * $interval;
    }

    protected function calculateUptime(array $timeRange): float
    {
        // Simplified uptime calculation - in production this would check actual downtime records
        return 99.9; // Placeholder
    }

    protected function calculatePerformanceScore(Collection $requests): int
    {
        if ($requests->isEmpty()) return 100;

        $score = 100;

        // Response time impact
        $avgResponseTime = $requests->avg('response_time');
        $responseTarget = config('performance.targets.api.p95_response_time', 300);
        if ($avgResponseTime > $responseTarget) {
            $score -= min(30, ($avgResponseTime - $responseTarget) / $responseTarget * 30);
        }

        // Error rate impact
        $errorRate = $this->calculateErrorRate($requests);
        $errorTarget = config('performance.targets.api.error_rate', 0.1);
        if ($errorRate > $errorTarget) {
            $score -= min(40, ($errorRate - $errorTarget) / $errorTarget * 40);
        }

        return max(0, round($score));
    }

    // Additional methods for detailed metrics, SLA compliance, etc. would be implemented here
    protected function getDetailedMetrics(array $timeRange): array { return []; }
    protected function getSLACompliance(array $timeRange): array { return []; }
    protected function getCapacityAnalysis(array $timeRange): array { return []; }
    protected function getOptimizationOpportunities(array $timeRange): array { return []; }
    protected function getRecommendations(array $timeRange): array { return []; }
    protected function getComparativeAnalysis(array $timeRange): array { return []; }
}