<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Services\Performance\PerformanceMonitor;
use Symfony\Component\HttpFoundation\Response;

/**
 * Performance monitoring middleware for tracking API response times,
 * database query performance, and memory usage
 */
class PerformanceMonitoring
{
    protected PerformanceMonitor $monitor;

    // Performance thresholds
    const SLOW_REQUEST_THRESHOLD = 1000; // ms
    const MEMORY_WARNING_THRESHOLD = 50; // MB
    const DB_QUERY_WARNING_THRESHOLD = 100; // ms

    public function __construct(PerformanceMonitor $monitor)
    {
        $this->monitor = $monitor;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);
        $startMemory = memory_get_usage(true);
        $startQueries = $this->getQueryCount();

        // Enable query logging for performance analysis
        DB::enableQueryLog();

        $response = $next($request);

        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);
        $endQueries = $this->getQueryCount();

        $metrics = [
            'route' => $request->route()?->getName() ?? $request->path(),
            'method' => $request->method(),
            'response_time' => round(($endTime - $startTime) * 1000, 2), // ms
            'memory_usage' => round(($endMemory - $startMemory) / 1024 / 1024, 2), // MB
            'peak_memory' => round(memory_get_peak_usage(true) / 1024 / 1024, 2), // MB
            'query_count' => $endQueries - $startQueries,
            'status_code' => $response->getStatusCode(),
            'user_id' => auth()->id(),
            'tenant_id' => tenant('id'),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'timestamp' => now()->toISOString()
        ];

        // Analyze slow queries
        $queries = DB::getQueryLog();
        $slowQueries = array_filter($queries, function($query) {
            return $query['time'] > self::DB_QUERY_WARNING_THRESHOLD;
        });

        if (!empty($slowQueries)) {
            $metrics['slow_queries'] = array_map(function($query) {
                return [
                    'sql' => $query['query'],
                    'time' => $query['time'],
                    'bindings' => $query['bindings']
                ];
            }, $slowQueries);
        }

        // Log performance metrics
        $this->logPerformanceMetrics($metrics);

        // Store metrics for monitoring
        $this->monitor->recordMetrics($metrics);

        // Add performance headers
        $response->headers->set('X-Response-Time', $metrics['response_time'] . 'ms');
        $response->headers->set('X-Memory-Usage', $metrics['memory_usage'] . 'MB');
        $response->headers->set('X-Query-Count', $metrics['query_count']);

        // Check for performance issues
        $this->checkPerformanceThresholds($metrics);

        return $response;
    }

    protected function getQueryCount(): int
    {
        return count(DB::getQueryLog());
    }

    protected function logPerformanceMetrics(array $metrics): void
    {
        $logLevel = 'info';
        $context = [];

        // Determine log level based on performance
        if ($metrics['response_time'] > self::SLOW_REQUEST_THRESHOLD) {
            $logLevel = 'warning';
            $context['reason'] = 'slow_request';
        }

        if ($metrics['memory_usage'] > self::MEMORY_WARNING_THRESHOLD) {
            $logLevel = 'warning';
            $context['reason'] = 'high_memory_usage';
        }

        if (!empty($metrics['slow_queries'])) {
            $logLevel = 'warning';
            $context['reason'] = 'slow_queries';
        }

        Log::channel('performance')->{$logLevel}('Request performance metrics', array_merge($metrics, $context));
    }

    protected function checkPerformanceThresholds(array $metrics): void
    {
        // Alert on slow requests
        if ($metrics['response_time'] > self::SLOW_REQUEST_THRESHOLD) {
            $this->monitor->recordAlert('slow_request', [
                'route' => $metrics['route'],
                'response_time' => $metrics['response_time'],
                'threshold' => self::SLOW_REQUEST_THRESHOLD
            ]);
        }

        // Alert on high memory usage
        if ($metrics['memory_usage'] > self::MEMORY_WARNING_THRESHOLD) {
            $this->monitor->recordAlert('high_memory_usage', [
                'route' => $metrics['route'],
                'memory_usage' => $metrics['memory_usage'],
                'threshold' => self::MEMORY_WARNING_THRESHOLD
            ]);
        }

        // Alert on slow queries
        if (!empty($metrics['slow_queries'])) {
            $this->monitor->recordAlert('slow_queries', [
                'route' => $metrics['route'],
                'query_count' => count($metrics['slow_queries']),
                'queries' => $metrics['slow_queries']
            ]);
        }
    }
}