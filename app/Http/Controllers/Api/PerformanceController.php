<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Performance\PerformanceDashboard;
use App\Services\Performance\PerformanceMonitor;
use App\Services\Performance\LoadTester;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * API controller for performance monitoring dashboard
 */
class PerformanceController extends Controller
{
    protected PerformanceDashboard $dashboard;
    protected PerformanceMonitor $monitor;
    protected LoadTester $loadTester;

    public function __construct(
        PerformanceDashboard $dashboard,
        PerformanceMonitor $monitor,
        LoadTester $loadTester
    ) {
        $this->dashboard = $dashboard;
        $this->monitor = $monitor;
        $this->loadTester = $loadTester;

        // Only admins can access performance data
        $this->middleware(function ($request, $next) {
            if (!Gate::allows('admin-access')) {
                abort(403, 'Unauthorized access to performance data');
            }
            return $next($request);
        });
    }

    /**
     * Get real-time dashboard data
     */
    public function dashboard(): JsonResponse
    {
        try {
            $data = $this->dashboard->getRealtimeDashboard();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to load dashboard data',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get system health status
     */
    public function health(): JsonResponse
    {
        try {
            $health = $this->monitor->getSystemHealth();

            return response()->json([
                'success' => true,
                'health' => $health,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get health status',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get current performance metrics
     */
    public function metrics(): JsonResponse
    {
        try {
            $metrics = $this->monitor->getCurrentMetrics();

            return response()->json([
                'success' => true,
                'metrics' => $metrics,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get performance metrics',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get historical trends
     */
    public function trends(Request $request): JsonResponse
    {
        $request->validate([
            'period' => 'string|in:1h,24h,7d,30d',
        ]);

        try {
            $period = $request->get('period', '24h');
            $trends = $this->dashboard->getHistoricalTrends($period);

            return response()->json([
                'success' => true,
                'trends' => $trends,
                'period' => $period,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get historical trends',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get performance report
     */
    public function report(Request $request): JsonResponse
    {
        $request->validate([
            'period' => 'string|in:24h,7d,30d',
            'format' => 'string|in:json,summary',
        ]);

        try {
            $period = $request->get('period', '7d');
            $format = $request->get('format', 'json');

            $report = $this->dashboard->getPerformanceReport($period);

            if ($format === 'summary') {
                $report = $this->extractReportSummary($report);
            }

            return response()->json([
                'success' => true,
                'report' => $report,
                'period' => $period,
                'format' => $format,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to generate performance report',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get active alerts
     */
    public function alerts(): JsonResponse
    {
        try {
            $alerts = $this->monitor->getActiveAlerts();

            return response()->json([
                'success' => true,
                'alerts' => $alerts,
                'count' => count($alerts),
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get alerts',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Acknowledge an alert
     */
    public function acknowledgeAlert(Request $request): JsonResponse
    {
        $request->validate([
            'alert_id' => 'required|string',
            'acknowledged_by' => 'required|string',
            'note' => 'string|nullable',
        ]);

        try {
            $result = $this->monitor->acknowledgeAlert(
                $request->get('alert_id'),
                $request->get('acknowledged_by'),
                $request->get('note')
            );

            return response()->json([
                'success' => true,
                'acknowledged' => $result,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to acknowledge alert',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get slow endpoints analysis
     */
    public function slowEndpoints(Request $request): JsonResponse
    {
        $request->validate([
            'limit' => 'integer|min:1|max:50',
            'period' => 'string|in:1h,24h,7d',
        ]);

        try {
            $limit = $request->get('limit', 10);
            $period = $request->get('period', '24h');

            $slowEndpoints = $this->monitor->getSlowEndpoints($limit, $period);

            return response()->json([
                'success' => true,
                'slow_endpoints' => $slowEndpoints,
                'limit' => $limit,
                'period' => $period,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get slow endpoints',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get error analysis
     */
    public function errors(Request $request): JsonResponse
    {
        $request->validate([
            'period' => 'string|in:1h,24h,7d',
            'group_by' => 'string|in:route,status_code,hour',
        ]);

        try {
            $period = $request->get('period', '24h');
            $groupBy = $request->get('group_by', 'route');

            $errorAnalysis = $this->monitor->getErrorAnalysis($period, $groupBy);

            return response()->json([
                'success' => true,
                'error_analysis' => $errorAnalysis,
                'period' => $period,
                'group_by' => $groupBy,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get error analysis',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get resource usage statistics
     */
    public function resources(): JsonResponse
    {
        try {
            $resources = $this->monitor->getResourceUsage();

            return response()->json([
                'success' => true,
                'resources' => $resources,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get resource usage',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Trigger quick load test
     */
    public function quickLoadTest(Request $request): JsonResponse
    {
        $request->validate([
            'duration' => 'integer|min:30|max:300',
            'users' => 'integer|min:1|max:20',
        ]);

        try {
            if (!config('performance.load_testing.enabled')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Load testing is disabled',
                ], 403);
            }

            $duration = $request->get('duration', 60);
            $users = $request->get('users', 5);

            // Check if load test was recently run
            if (!$request->get('force') && $this->wasLoadTestRecentlyRun()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Load test was recently run. Wait before running another test.',
                ], 429);
            }

            $config = [
                'max_users' => $users,
                'test_duration' => $duration,
                'ramp_up_time' => min(30, $duration / 3),
            ];

            $results = $this->loadTester->runLoadTest($config);

            // Store test completion timestamp
            Cache::put('last_load_test_run', now(), now()->addHour());

            return response()->json([
                'success' => true,
                'results' => $results,
                'config' => $config,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Load test failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get capacity analysis
     */
    public function capacity(Request $request): JsonResponse
    {
        $request->validate([
            'period' => 'string|in:24h,7d,30d',
        ]);

        try {
            $period = $request->get('period', '7d');
            $capacity = $this->monitor->getCapacityAnalysis($period);

            return response()->json([
                'success' => true,
                'capacity' => $capacity,
                'period' => $period,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get capacity analysis',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get Web Vitals data
     */
    public function webVitals(Request $request): JsonResponse
    {
        $request->validate([
            'period' => 'string|in:1h,24h,7d',
        ]);

        try {
            $period = $request->get('period', '24h');
            $webVitals = $this->monitor->getWebVitals($period);

            return response()->json([
                'success' => true,
                'web_vitals' => $webVitals,
                'period' => $period,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get Web Vitals data',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Export performance data
     */
    public function export(Request $request): JsonResponse
    {
        $request->validate([
            'type' => 'required|string|in:dashboard,report,trends,alerts',
            'period' => 'string|in:24h,7d,30d',
            'format' => 'string|in:json,csv',
        ]);

        try {
            $type = $request->get('type');
            $period = $request->get('period', '7d');
            $format = $request->get('format', 'json');

            $data = match($type) {
                'dashboard' => $this->dashboard->getRealtimeDashboard(),
                'report' => $this->dashboard->getPerformanceReport($period),
                'trends' => $this->dashboard->getHistoricalTrends($period),
                'alerts' => $this->monitor->getActiveAlerts(),
                default => throw new \InvalidArgumentException('Invalid export type')
            };

            $filename = "performance_{$type}_" . date('Y-m-d_H-i-s');

            if ($format === 'csv') {
                $csvData = $this->convertToCsv($data, $type);
                $filepath = storage_path("exports/{$filename}.csv");

                if (!file_exists(dirname($filepath))) {
                    mkdir(dirname($filepath), 0755, true);
                }

                file_put_contents($filepath, $csvData);

                return response()->json([
                    'success' => true,
                    'export_path' => $filepath,
                    'filename' => "{$filename}.csv",
                    'format' => 'csv',
                ]);
            } else {
                $filepath = storage_path("exports/{$filename}.json");

                if (!file_exists(dirname($filepath))) {
                    mkdir(dirname($filepath), 0755, true);
                }

                file_put_contents($filepath, json_encode($data, JSON_PRETTY_PRINT));

                return response()->json([
                    'success' => true,
                    'export_path' => $filepath,
                    'filename' => "{$filename}.json",
                    'format' => 'json',
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Export failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get optimization recommendations
     */
    public function recommendations(): JsonResponse
    {
        try {
            $recommendations = $this->monitor->getOptimizationRecommendations();

            return response()->json([
                'success' => true,
                'recommendations' => $recommendations,
                'count' => count($recommendations),
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get recommendations',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Helper methods
     */
    protected function extractReportSummary(array $report): array
    {
        return [
            'executive_summary' => $report['executive_summary'] ?? [],
            'key_metrics' => $this->extractKeyMetrics($report),
            'recommendations_count' => count($report['recommendations'] ?? []),
            'sla_compliance' => $report['sla_compliance'] ?? [],
            'generated_at' => $report['generated_at'] ?? now()->toISOString(),
        ];
    }

    protected function extractKeyMetrics(array $report): array
    {
        $metrics = [];

        if (isset($report['performance_metrics'])) {
            $perfMetrics = $report['performance_metrics'];

            $metrics['response_time_p95'] = $perfMetrics['response_time_p95'] ?? null;
            $metrics['error_rate'] = $perfMetrics['error_rate'] ?? null;
            $metrics['availability'] = $perfMetrics['availability'] ?? null;
            $metrics['throughput'] = $perfMetrics['throughput'] ?? null;
        }

        return $metrics;
    }

    protected function wasLoadTestRecentlyRun(): bool
    {
        $lastRun = Cache::get('last_load_test_run');
        if (!$lastRun) {
            return false;
        }

        return $lastRun->addMinutes(30) > now(); // 30-minute cooldown
    }

    protected function convertToCsv(array $data, string $type): string
    {
        // This is a simplified CSV conversion
        // In a real implementation, you'd want more sophisticated CSV handling

        $output = '';

        switch ($type) {
            case 'dashboard':
                $output = $this->dashboardToCsv($data);
                break;
            case 'trends':
                $output = $this->trendsToCsv($data);
                break;
            case 'alerts':
                $output = $this->alertsToCsv($data);
                break;
            default:
                $output = json_encode($data);
        }

        return $output;
    }

    protected function dashboardToCsv(array $data): string
    {
        $csv = "Metric,Value,Timestamp\n";

        if (isset($data['current_metrics'])) {
            foreach ($data['current_metrics'] as $metric => $value) {
                $csv .= "\"{$metric}\",\"{$value}\",\"" . now()->toISOString() . "\"\n";
            }
        }

        return $csv;
    }

    protected function trendsToCsv(array $data): string
    {
        $csv = "Time,Metric,Value\n";

        foreach ($data as $metricName => $metricData) {
            if (is_array($metricData) && $metricName !== 'period' && $metricName !== 'generated_at') {
                foreach ($metricData as $timestamp => $value) {
                    $csv .= "\"{$timestamp}\",\"{$metricName}\",\"{$value}\"\n";
                }
            }
        }

        return $csv;
    }

    protected function alertsToCsv(array $alerts): string
    {
        $csv = "Type,Severity,Message,Created At\n";

        foreach ($alerts as $alert) {
            $type = $alert['type'] ?? '';
            $severity = $alert['severity'] ?? '';
            $message = str_replace('"', '""', $alert['message'] ?? '');
            $createdAt = $alert['created_at'] ?? '';

            $csv .= "\"{$type}\",\"{$severity}\",\"{$message}\",\"{$createdAt}\"\n";
        }

        return $csv;
    }
}