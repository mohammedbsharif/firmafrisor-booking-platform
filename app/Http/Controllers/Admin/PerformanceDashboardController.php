<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Performance\PerformanceMonitor;
use App\Services\Performance\PerformanceOptimizer;
use App\Services\Performance\AlertManager;
use App\Models\Admin\PerformanceAlert;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

/**
 * Performance Dashboard Controller
 * Provides admin interface for monitoring system performance and managing optimizations
 */
class PerformanceDashboardController extends Controller
{
    protected PerformanceMonitor $monitor;
    protected PerformanceOptimizer $optimizer;
    protected AlertManager $alertManager;

    public function __construct(
        PerformanceMonitor $monitor,
        PerformanceOptimizer $optimizer,
        AlertManager $alertManager
    ) {
        $this->monitor = $monitor;
        $this->optimizer = $optimizer;
        $this->alertManager = $alertManager;
    }

    /**
     * Show the performance dashboard
     */
    public function index()
    {
        $systemStatus = $this->monitor->getSystemStatus();
        $activeAlerts = $this->alertManager->getActiveAlerts();
        $recommendations = $this->optimizer->getOptimizationRecommendations();

        return view('admin.performance.dashboard', compact(
            'systemStatus',
            'activeAlerts',
            'recommendations'
        ));
    }

    /**
     * Get real-time system status
     */
    public function getSystemStatus(): JsonResponse
    {
        try {
            $status = $this->monitor->getSystemStatus();

            return response()->json([
                'success' => true,
                'data' => $status
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get system status: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get performance trends
     */
    public function getTrends(Request $request): JsonResponse
    {
        try {
            $hours = $request->input('hours', 24);
            $trends = $this->monitor->getPerformanceTrends($hours);

            return response()->json([
                'success' => true,
                'data' => $trends
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get performance trends: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get performance report for date range
     */
    public function getReport(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date'
            ]);

            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);

            $report = $this->monitor->getPerformanceReport($startDate, $endDate);

            return response()->json([
                'success' => true,
                'data' => $report
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to generate performance report: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get active alerts
     */
    public function getAlerts(): JsonResponse
    {
        try {
            $alerts = $this->alertManager->getActiveAlerts();

            return response()->json([
                'success' => true,
                'data' => $alerts
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get alerts: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get alert statistics
     */
    public function getAlertStatistics(Request $request): JsonResponse
    {
        try {
            $days = $request->input('days', 7);
            $statistics = $this->alertManager->getAlertStatistics($days);

            return response()->json([
                'success' => true,
                'data' => $statistics
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get alert statistics: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Acknowledge an alert
     */
    public function acknowledgeAlert(Request $request, int $alertId): JsonResponse
    {
        try {
            $success = $this->alertManager->acknowledgeAlert($alertId, auth()->id());

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Alert acknowledged successfully'
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Failed to acknowledge alert'
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to acknowledge alert: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Resolve an alert
     */
    public function resolveAlert(Request $request, int $alertId): JsonResponse
    {
        try {
            $request->validate([
                'resolution' => 'nullable|string|max:1000'
            ]);

            $success = $this->alertManager->resolveAlert(
                $alertId,
                auth()->id(),
                $request->input('resolution')
            );

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Alert resolved successfully'
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Failed to resolve alert'
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to resolve alert: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Suppress alerts of a specific type
     */
    public function suppressAlertType(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'type' => 'required|string|max:100',
                'duration_minutes' => 'required|integer|min:1|max:1440'
            ]);

            $success = $this->alertManager->suppressAlertType(
                $request->input('type'),
                $request->input('duration_minutes'),
                auth()->id()
            );

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Alert type suppressed successfully'
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Failed to suppress alert type'
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to suppress alert type: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Run performance optimization
     */
    public function runOptimization(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'type' => 'nullable|string|in:database,cache,laravel,memory,filesystem,all'
            ]);

            $optimizationType = $request->input('type', 'all');

            if ($optimizationType === 'all') {
                $results = $this->optimizer->optimize();
            } else {
                // Run specific optimization type
                $method = 'optimize' . ucfirst($optimizationType);
                if (method_exists($this->optimizer, $method)) {
                    $results = [$optimizationType => $this->optimizer->$method()];
                } else {
                    return response()->json([
                        'success' => false,
                        'error' => 'Invalid optimization type'
                    ], 400);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $results,
                'message' => 'Optimization completed successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Optimization failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get optimization recommendations
     */
    public function getOptimizationRecommendations(): JsonResponse
    {
        try {
            $recommendations = $this->optimizer->getOptimizationRecommendations();

            return response()->json([
                'success' => true,
                'data' => $recommendations
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get recommendations: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update performance thresholds
     */
    public function updateThresholds(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'thresholds' => 'required|array',
                'thresholds.*.name' => 'required|string',
                'thresholds.*.value' => 'required|numeric|min:0'
            ]);

            $thresholds = [];
            foreach ($request->input('thresholds') as $threshold) {
                $thresholds[$threshold['name']] = $threshold['value'];
            }

            $this->monitor->updateThresholds($thresholds);

            return response()->json([
                'success' => true,
                'message' => 'Performance thresholds updated successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to update thresholds: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get current performance thresholds
     */
    public function getThresholds(): JsonResponse
    {
        try {
            $thresholds = $this->monitor->getThresholds();

            return response()->json([
                'success' => true,
                'data' => $thresholds
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to get thresholds: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Record a custom business metric
     */
    public function recordBusinessMetric(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:100',
                'value' => 'required|numeric',
                'tags' => 'nullable|array'
            ]);

            $this->monitor->recordBusinessMetric(
                $request->input('name'),
                $request->input('value'),
                $request->input('tags', [])
            );

            return response()->json([
                'success' => true,
                'message' => 'Business metric recorded successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to record business metric: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export performance data
     */
    public function exportData(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date',
                'format' => 'required|string|in:json,csv,excel'
            ]);

            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
            $format = $request->input('format');

            // Generate export (implementation would depend on chosen export library)
            $exportData = $this->monitor->getPerformanceReport($startDate, $endDate);

            return response()->json([
                'success' => true,
                'data' => $exportData,
                'message' => 'Data exported successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to export data: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Test performance monitoring system
     */
    public function testMonitoring(): JsonResponse
    {
        try {
            // Generate test metrics
            $testMetrics = [
                'route' => 'test.monitoring',
                'method' => 'GET',
                'response_time' => rand(100, 2000),
                'memory_usage' => rand(10, 100),
                'query_count' => rand(1, 10),
                'status_code' => 200,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'timestamp' => now()->toISOString()
            ];

            $this->monitor->recordMetrics($testMetrics);

            // Generate test alert
            $this->monitor->recordAlert('test_alert', [
                'message' => 'This is a test alert',
                'generated_by' => auth()->id(),
                'test_data' => $testMetrics
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Test monitoring data generated successfully',
                'data' => $testMetrics
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to test monitoring: ' . $e->getMessage()
            ], 500);
        }
    }
}