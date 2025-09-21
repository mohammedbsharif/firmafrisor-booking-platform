<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Services\Performance\PerformanceMonitor;
use App\Services\Performance\MetricsCollector;
use App\Services\Performance\PerformanceAnalyzer;
use App\Services\Performance\PerformanceOptimizer;
use App\Services\Performance\DatabaseOptimizer;
use App\Services\Performance\CacheOptimizer;
use App\Services\Performance\QueryOptimizer;
use App\Services\Performance\FrontendOptimizer;
use App\Services\Performance\LoadTester;
use App\Services\Performance\PerformanceDashboard;
use App\Services\Performance\AlertManager;
use App\Http\Middleware\PerformanceTracker;

/**
 * Performance monitoring service provider
 */
class PerformanceServiceProvider extends ServiceProvider
{
    /**
     * Register performance monitoring services
     */
    public function register(): void
    {
        // Core performance services
        $this->app->singleton(MetricsCollector::class);
        $this->app->singleton(PerformanceAnalyzer::class);
        $this->app->singleton(AlertManager::class);

        // Performance monitor with dependencies
        $this->app->singleton(PerformanceMonitor::class, function ($app) {
            return new PerformanceMonitor(
                $app->make(AlertManager::class),
                $app->make(MetricsCollector::class),
                $app->make(PerformanceAnalyzer::class)
            );
        });

        // Optimization services
        $this->app->singleton(QueryOptimizer::class, function ($app) {
            return new QueryOptimizer(
                $app->make(MetricsCollector::class)
            );
        });

        $this->app->singleton(DatabaseOptimizer::class);
        $this->app->singleton(CacheOptimizer::class);

        $this->app->singleton(FrontendOptimizer::class, function ($app) {
            return new FrontendOptimizer(
                $app->make(MetricsCollector::class)
            );
        });

        // Performance optimizer with dependencies
        $this->app->singleton(PerformanceOptimizer::class, function ($app) {
            return new PerformanceOptimizer(
                $app->make(DatabaseOptimizer::class),
                $app->make(CacheOptimizer::class),
                $app->make(QueryOptimizer::class)
            );
        });

        // Dashboard and load testing
        $this->app->singleton(PerformanceDashboard::class, function ($app) {
            return new PerformanceDashboard(
                $app->make(MetricsCollector::class),
                $app->make(PerformanceAnalyzer::class)
            );
        });

        $this->app->singleton(LoadTester::class, function ($app) {
            return new LoadTester(
                $app->make(MetricsCollector::class),
                $app->make(PerformanceMonitor::class)
            );
        });
    }

    /**
     * Bootstrap performance monitoring services
     */
    public function boot(): void
    {
        if (!config('performance.enabled', false)) {
            return;
        }

        // Register performance tracking middleware
        $router = $this->app['router'];
        $router->aliasMiddleware('performance.tracker', PerformanceTracker::class);

        // Auto-register performance middleware for API routes
        $router->pushMiddlewareToGroup('api', 'performance.tracker');

        // Register routes
        $this->loadRoutesFrom(base_path('routes/performance.php'));

        // Register console commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Console\Commands\PerformanceOptimize::class,
                \App\Console\Commands\PerformanceMonitor::class,
                \App\Console\Commands\PerformanceAnalyze::class,
                \App\Console\Commands\PerformanceScheduler::class,
            ]);
        }

        // Register authorization gates
        $this->registerGates();

        // Boot performance monitoring
        $this->bootPerformanceMonitoring();
    }

    /**
     * Register authorization gates for performance features
     */
    protected function registerGates(): void
    {
        Gate::define('access-performance-dashboard', function ($user) {
            // Only allow admin users to access performance data
            return $user && $user->hasRole('admin');
        });

        Gate::define('manage-performance-settings', function ($user) {
            // Only allow super admin users to manage performance settings
            return $user && $user->hasRole('super_admin');
        });

        Gate::define('run-load-tests', function ($user) {
            // Only allow admin users to run load tests
            return $user && $user->hasRole('admin');
        });

        Gate::define('view-performance-reports', function ($user) {
            // Allow admin and manager users to view reports
            return $user && ($user->hasRole('admin') || $user->hasRole('manager'));
        });
    }

    /**
     * Boot performance monitoring
     */
    protected function bootPerformanceMonitoring(): void
    {
        try {
            // Initialize performance monitor
            $monitor = $this->app->make(PerformanceMonitor::class);

            // Start background monitoring
            $monitor->startBackgroundMonitoring();

            // Register performance event listeners
            $this->registerPerformanceEventListeners();

        } catch (\Exception $e) {
            // Log error but don't fail application boot
            logger()->error('Failed to boot performance monitoring', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Register performance event listeners
     */
    protected function registerPerformanceEventListeners(): void
    {
        // Listen for query events
        \DB::listen(function ($query) {
            if (config('performance.monitoring.database_queries', true)) {
                $this->app->make(MetricsCollector::class)->store([
                    'type' => 'database_query',
                    'sql' => $query->sql,
                    'time' => $query->time,
                    'connection' => $query->connectionName,
                    'timestamp' => now()->timestamp,
                ]);
            }
        });

        // Listen for cache events
        \Cache::extend('performance', function ($app) {
            return new \App\Services\Performance\Drivers\PerformanceCacheStore(
                $app['cache.store'],
                $app->make(MetricsCollector::class)
            );
        });

        // Listen for HTTP events
        $this->app['events']->listen('kernel.handled', function ($request, $response) {
            if (config('performance.monitoring.http_requests', true)) {
                $this->app->make(MetricsCollector::class)->store([
                    'type' => 'http_request_completed',
                    'method' => $request->method(),
                    'uri' => $request->getRequestUri(),
                    'status_code' => $response->getStatusCode(),
                    'timestamp' => now()->timestamp,
                ]);
            }
        });

        // Listen for queue events
        \Queue::after(function ($event) {
            if (config('performance.monitoring.queue_jobs', true)) {
                $this->app->make(MetricsCollector::class)->store([
                    'type' => 'queue_job_processed',
                    'job' => get_class($event->job),
                    'queue' => $event->job->getQueue(),
                    'timestamp' => now()->timestamp,
                ]);
            }
        });
    }

    /**
     * Get the services provided by the provider
     */
    public function provides(): array
    {
        return [
            PerformanceMonitor::class,
            MetricsCollector::class,
            PerformanceAnalyzer::class,
            PerformanceOptimizer::class,
            DatabaseOptimizer::class,
            CacheOptimizer::class,
            QueryOptimizer::class,
            FrontendOptimizer::class,
            LoadTester::class,
            PerformanceDashboard::class,
            AlertManager::class,
        ];
    }
}