<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Services\Performance\PerformanceMonitor;
use App\Services\Performance\MetricsCollector;
use Carbon\Carbon;

/**
 * Performance tracking middleware to monitor request performance,
 * database queries, memory usage, and response times
 */
class PerformanceTracker
{
    protected PerformanceMonitor $monitor;
    protected MetricsCollector $collector;

    public function __construct(
        PerformanceMonitor $monitor,
        MetricsCollector $collector
    ) {
        $this->monitor = $monitor;
        $this->collector = $collector;
    }

    /**
     * Handle an incoming request
     */
    public function handle(Request $request, Closure $next)
    {
        // Skip performance tracking for certain routes
        if ($this->shouldSkipTracking($request)) {
            return $next($request);
        }

        $startTime = microtime(true);
        $startMemory = memory_get_usage(true);
        $startQueries = $this->getQueryCount();

        // Track request start
        $this->trackRequestStart($request, $startTime);

        // Process request
        $response = $next($request);

        // Calculate metrics
        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);
        $endQueries = $this->getQueryCount();

        $metrics = [
            'response_time' => ($endTime - $startTime) * 1000, // ms
            'memory_usage' => $endMemory - $startMemory, // bytes
            'memory_peak' => memory_get_peak_usage(true), // bytes
            'query_count' => $endQueries - $startQueries,
            'status_code' => $response->getStatusCode(),
            'route' => $request->route()?->getName() ?: $request->path(),
            'method' => $request->method(),
            'tenant_id' => tenant('id'),
            'user_agent' => $request->userAgent(),
            'ip' => $request->ip(),
        ];

        // Track performance metrics
        $this->trackRequestComplete($request, $response, $metrics);

        // Add performance headers for debugging
        if (config('app.debug')) {
            $response->headers->set('X-Response-Time', round($metrics['response_time'], 2) . 'ms');
            $response->headers->set('X-Memory-Usage', $this->formatBytes($metrics['memory_usage']));
            $response->headers->set('X-Query-Count', $metrics['query_count']);
        }

        return $response;
    }

    /**
     * Check if performance tracking should be skipped for this request
     */
    protected function shouldSkipTracking(Request $request): bool
    {
        // Skip for health checks, assets, and internal routes
        $skipRoutes = [
            'health',
            'ping',
            'metrics',
            'assets/*',
            '_debugbar/*',
            'telescope/*',
        ];

        foreach ($skipRoutes as $route) {
            if ($request->is($route)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Track request start
     */
    protected function trackRequestStart(Request $request, float $startTime): void
    {
        $this->collector->store([
            'type' => 'request_start',
            'timestamp' => $startTime,
            'route' => $request->route()?->getName() ?: $request->path(),
            'method' => $request->method(),
            'tenant_id' => tenant('id'),
            'session_id' => $request->session()->getId(),
        ]);
    }

    /**
     * Track request completion with all metrics
     */
    protected function trackRequestComplete(Request $request, $response, array $metrics): void
    {
        // Store detailed metrics
        $this->collector->store([
            'type' => 'request_performance',
            'tenant_id' => $metrics['tenant_id'],
            'route' => $metrics['route'],
            'method' => $metrics['method'],
            'status_code' => $metrics['status_code'],
            'response_time' => $metrics['response_time'],
            'memory_usage' => $metrics['memory_usage'],
            'memory_peak' => $metrics['memory_peak'],
            'query_count' => $metrics['query_count'],
            'timestamp' => now()->timestamp,
            'user_agent' => $metrics['user_agent'],
            'ip_hash' => hash('sha256', $metrics['ip']), // Privacy-safe IP tracking
        ]);

        // Check for performance violations
        $this->checkPerformanceViolations($metrics);

        // Track Web Vitals approximations for API requests
        $this->trackWebVitalsApproximation($request, $metrics);

        // Track business metrics for key endpoints
        $this->trackBusinessMetrics($request, $response, $metrics);
    }

    /**
     * Check for performance threshold violations
     */
    protected function checkPerformanceViolations(array $metrics): void
    {
        $targets = config('performance.targets.api');

        // Check response time violations
        if ($metrics['response_time'] > $targets['p95_response_time']) {
            $this->monitor->recordViolation('api_response_time', [
                'current' => $metrics['response_time'],
                'target' => $targets['p95_response_time'],
                'route' => $metrics['route'],
                'severity' => $metrics['response_time'] > $targets['p99_response_time'] ? 'critical' : 'warning',
            ]);
        }

        // Check query count violations
        if ($metrics['query_count'] > 20) { // Threshold for N+1 detection
            $this->monitor->recordViolation('excessive_queries', [
                'query_count' => $metrics['query_count'],
                'route' => $metrics['route'],
                'severity' => $metrics['query_count'] > 50 ? 'critical' : 'warning',
            ]);
        }

        // Check memory usage violations
        $memoryLimitMB = $this->getMemoryLimitMB();
        $memoryUsageMB = $metrics['memory_peak'] / 1024 / 1024;
        $memoryPercentage = ($memoryUsageMB / $memoryLimitMB) * 100;

        if ($memoryPercentage > config('performance.targets.system.memory_usage')) {
            $this->monitor->recordViolation('memory_usage', [
                'current_mb' => round($memoryUsageMB, 2),
                'limit_mb' => $memoryLimitMB,
                'percentage' => round($memoryPercentage, 2),
                'route' => $metrics['route'],
                'severity' => $memoryPercentage > 90 ? 'critical' : 'warning',
            ]);
        }
    }

    /**
     * Track Web Vitals approximation for API responses
     */
    protected function trackWebVitalsApproximation(Request $request, array $metrics): void
    {
        // For AJAX requests that update UI, track as Core Web Vitals approximation
        if ($request->ajax() || $request->wantsJson()) {
            $this->collector->store([
                'type' => 'web_vitals_approximation',
                'tenant_id' => $metrics['tenant_id'],
                'route' => $metrics['route'],
                'response_time' => $metrics['response_time'], // Approximates FID
                'timestamp' => now()->timestamp,
            ]);
        }
    }

    /**
     * Track business-specific metrics
     */
    protected function trackBusinessMetrics(Request $request, $response, array $metrics): void
    {
        $route = $metrics['route'];

        // Track availability generation performance
        if (str_contains($route, 'availability') || str_contains($route, 'slots')) {
            $this->collector->store([
                'type' => 'availability_performance',
                'tenant_id' => $metrics['tenant_id'],
                'generation_time' => $metrics['response_time'],
                'success' => $response->getStatusCode() < 400,
                'timestamp' => now()->timestamp,
            ]);

            // Check against business target
            $target = config('performance.targets.business.availability_generation_time');
            if ($metrics['response_time'] > $target) {
                $this->monitor->recordViolation('availability_generation_slow', [
                    'current' => $metrics['response_time'],
                    'target' => $target,
                    'severity' => 'warning',
                ]);
            }
        }

        // Track booking creation performance
        if (str_contains($route, 'booking') && $request->isMethod('POST')) {
            $this->collector->store([
                'type' => 'booking_creation_performance',
                'tenant_id' => $metrics['tenant_id'],
                'creation_time' => $metrics['response_time'],
                'success' => $response->getStatusCode() < 400,
                'timestamp' => now()->timestamp,
            ]);
        }

        // Track search performance
        if (str_contains($route, 'search') || $request->has('search')) {
            $this->collector->store([
                'type' => 'search_performance',
                'tenant_id' => $metrics['tenant_id'],
                'search_time' => $metrics['response_time'],
                'query_count' => $metrics['query_count'],
                'timestamp' => now()->timestamp,
            ]);
        }
    }

    /**
     * Get current database query count
     */
    protected function getQueryCount(): int
    {
        return count(\DB::getQueryLog());
    }

    /**
     * Get PHP memory limit in MB
     */
    protected function getMemoryLimitMB(): int
    {
        $memoryLimit = ini_get('memory_limit');

        if ($memoryLimit === '-1') {
            return 512; // Default assumption for shared hosting
        }

        $value = (int) $memoryLimit;
        $unit = strtoupper(substr($memoryLimit, -1));

        switch ($unit) {
            case 'G':
                return $value * 1024;
            case 'M':
                return $value;
            case 'K':
                return $value / 1024;
            default:
                return $value / 1024 / 1024;
        }
    }

    /**
     * Format bytes into human readable format
     */
    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}