<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Performance\PerformanceOptimizer;
use App\Services\Performance\DatabaseOptimizer;
use App\Services\Performance\FrontendOptimizer;
use App\Services\Performance\CacheOptimizer;

/**
 * Console command for running comprehensive performance optimization
 */
class PerformanceOptimize extends Command
{
    protected $signature = 'performance:optimize
                          {--type=all : Type of optimization (all, database, frontend, cache)}
                          {--force : Force optimization even if recently run}
                          {--report : Generate optimization report}';

    protected $description = 'Run performance optimization for the booking platform';

    protected PerformanceOptimizer $optimizer;
    protected DatabaseOptimizer $dbOptimizer;
    protected FrontendOptimizer $frontendOptimizer;
    protected CacheOptimizer $cacheOptimizer;

    public function __construct(
        PerformanceOptimizer $optimizer,
        DatabaseOptimizer $dbOptimizer,
        FrontendOptimizer $frontendOptimizer,
        CacheOptimizer $cacheOptimizer
    ) {
        parent::__construct();
        $this->optimizer = $optimizer;
        $this->dbOptimizer = $dbOptimizer;
        $this->frontendOptimizer = $frontendOptimizer;
        $this->cacheOptimizer = $cacheOptimizer;
    }

    public function handle(): int
    {
        $type = $this->option('type');
        $force = $this->option('force');
        $generateReport = $this->option('report');

        $this->info('🚀 Starting Performance Optimization');
        $this->newLine();

        if (!config('performance.optimization.enabled')) {
            $this->error('Performance optimization is disabled in configuration');
            return self::FAILURE;
        }

        // Check if optimization was recently run (unless forced)
        if (!$force && $this->wasRecentlyOptimized()) {
            $this->warn('Performance optimization was run recently. Use --force to override.');
            return self::SUCCESS;
        }

        $startTime = microtime(true);
        $results = [];

        try {
            // Run optimizations based on type
            switch ($type) {
                case 'database':
                    $results['database'] = $this->optimizeDatabase();
                    break;

                case 'frontend':
                    $results['frontend'] = $this->optimizeFrontend();
                    break;

                case 'cache':
                    $results['cache'] = $this->optimizeCache();
                    break;

                case 'all':
                default:
                    $results = $this->optimizeAll();
                    break;
            }

            $duration = round(microtime(true) - $startTime, 2);

            $this->displayResults($results, $duration);

            if ($generateReport) {
                $this->generateOptimizationReport($results, $duration);
            }

            $this->recordOptimizationRun($type, $results, $duration);

            $this->info('✅ Performance optimization completed successfully');
            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error('❌ Performance optimization failed: ' . $e->getMessage());
            $this->line('Stack trace:');
            $this->line($e->getTraceAsString());
            return self::FAILURE;
        }
    }

    /**
     * Run all optimizations
     */
    protected function optimizeAll(): array
    {
        $results = [];

        $this->task('Running comprehensive optimization', function () use (&$results) {
            $results = $this->optimizer->optimize();
        });

        return $results;
    }

    /**
     * Optimize database performance
     */
    protected function optimizeDatabase(): array
    {
        $results = [];

        $this->task('Optimizing database performance', function () use (&$results) {
            $results = $this->dbOptimizer->optimize();
        });

        $this->info('📊 Database optimization results:');
        $this->displayDatabaseResults($results);

        return $results;
    }

    /**
     * Optimize frontend performance
     */
    protected function optimizeFrontend(): array
    {
        $results = [];

        $this->task('Optimizing frontend performance', function () use (&$results) {
            $results = $this->frontendOptimizer->optimize();
        });

        $this->info('🎨 Frontend optimization results:');
        $this->displayFrontendResults($results);

        return $results;
    }

    /**
     * Optimize cache performance
     */
    protected function optimizeCache(): array
    {
        $results = [];

        $this->task('Optimizing cache performance', function () use (&$results) {
            $results = $this->cacheOptimizer->optimize();
        });

        $this->info('🗄️ Cache optimization results:');
        $this->displayCacheResults($results);

        return $results;
    }

    /**
     * Display optimization results
     */
    protected function displayResults(array $results, float $duration): void
    {
        $this->newLine();
        $this->info("📈 Optimization Summary (completed in {$duration}s)");
        $this->line(str_repeat('=', 60));

        foreach ($results as $category => $categoryResults) {
            $this->displayCategoryResults($category, $categoryResults);
        }
    }

    /**
     * Display category-specific results
     */
    protected function displayCategoryResults(string $category, array $results): void
    {
        $this->newLine();
        $this->line("📋 " . ucfirst($category) . " Optimization:");

        if (isset($results['error'])) {
            $this->error("  ❌ Failed: " . $results['error']);
            return;
        }

        switch ($category) {
            case 'database':
                $this->displayDatabaseResults($results);
                break;
            case 'frontend':
                $this->displayFrontendResults($results);
                break;
            case 'cache':
                $this->displayCacheResults($results);
                break;
            default:
                $this->displayGenericResults($results);
                break;
        }
    }

    /**
     * Display database optimization results
     */
    protected function displayDatabaseResults(array $results): void
    {
        if (isset($results['query_optimization']['optimized_queries'])) {
            $count = count($results['query_optimization']['optimized_queries']);
            $this->line("  🔍 Analyzed {$count} slow queries");
        }

        if (isset($results['index_optimization']['recommendations'])) {
            $count = count($results['index_optimization']['recommendations']);
            $this->line("  📊 Generated {$count} index recommendations");
        }

        if (isset($results['connection_optimization']['pool_optimized'])) {
            $this->line("  🔗 Connection pool optimized");
        }

        if (isset($results['maintenance']['tables_optimized'])) {
            $count = $results['maintenance']['tables_optimized'];
            $this->line("  🧹 Optimized {$count} database tables");
        }
    }

    /**
     * Display frontend optimization results
     */
    protected function displayFrontendResults(array $results): void
    {
        if (isset($results['bundle_optimization']['total_size_kb'])) {
            $size = $results['bundle_optimization']['total_size_kb'];
            $this->line("  📦 Bundle size: {$size} KB");
        }

        if (isset($results['image_optimization']['optimized_images'])) {
            $count = $results['image_optimization']['optimized_images'];
            $savings = round($results['image_optimization']['total_savings_mb'] ?? 0, 2);
            $this->line("  🖼️ Optimized {$count} images, saved {$savings} MB");
        }

        if (isset($results['service_worker']['service_worker_created'])) {
            $this->line("  ⚙️ Service worker configured");
        }

        if (isset($results['performance_budget'])) {
            $this->displayPerformanceBudget($results['performance_budget']);
        }
    }

    /**
     * Display cache optimization results
     */
    protected function displayCacheResults(array $results): void
    {
        if (isset($results['cache_warming']['warmed_routes'])) {
            $count = $results['cache_warming']['warmed_routes'];
            $this->line("  🔥 Warmed {$count} cache routes");
        }

        if (isset($results['cache_cleanup']['cleared_expired'])) {
            $count = $results['cache_cleanup']['cleared_expired'];
            $this->line("  🧹 Cleared {$count} expired cache entries");
        }

        if (isset($results['opcache_optimization']['status'])) {
            $this->line("  ⚡ OPcache optimized");
        }

        if (isset($results['hit_ratio_improvement'])) {
            $ratio = $results['hit_ratio_improvement'];
            $this->line("  📈 Cache hit ratio: {$ratio}%");
        }
    }

    /**
     * Display generic optimization results
     */
    protected function displayGenericResults(array $results): void
    {
        foreach ($results as $key => $value) {
            if (is_array($value)) {
                $this->line("  📋 {$key}: " . json_encode($value, JSON_PRETTY_PRINT));
            } else {
                $this->line("  ✅ {$key}: {$value}");
            }
        }
    }

    /**
     * Display performance budget compliance
     */
    protected function displayPerformanceBudget(array $budget): void
    {
        $this->line("  💰 Performance Budget:");

        foreach ($budget as $type => $data) {
            if (is_array($data) && isset($data['status'])) {
                $status = $data['status'] === 'within_budget' ? '✅' : '❌';
                $actual = $data['actual_kb'] ?? 0;
                $budgetLimit = $data['budget_kb'] ?? 0;
                $this->line("    {$status} {$type}: {$actual}KB / {$budgetLimit}KB");
            }
        }
    }

    /**
     * Generate optimization report
     */
    protected function generateOptimizationReport(array $results, float $duration): void
    {
        $reportPath = storage_path('logs/performance_optimization_' . date('Y-m-d_H-i-s') . '.json');

        $report = [
            'timestamp' => now()->toISOString(),
            'duration_seconds' => $duration,
            'command_options' => [
                'type' => $this->option('type'),
                'force' => $this->option('force'),
            ],
            'results' => $results,
            'recommendations' => $this->generateRecommendations($results),
        ];

        file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT));

        $this->info("📄 Optimization report saved to: {$reportPath}");
    }

    /**
     * Generate recommendations based on optimization results
     */
    protected function generateRecommendations(array $results): array
    {
        $recommendations = [];

        // Database recommendations
        if (isset($results['database']['query_optimization']['slow_queries'])) {
            $slowQueries = $results['database']['query_optimization']['slow_queries'];
            if (count($slowQueries) > 5) {
                $recommendations[] = 'High number of slow queries detected. Consider query optimization and indexing.';
            }
        }

        // Frontend recommendations
        if (isset($results['frontend']['performance_budget'])) {
            $budget = $results['frontend']['performance_budget'];
            foreach ($budget as $type => $data) {
                if (isset($data['status']) && $data['status'] === 'over_budget') {
                    $recommendations[] = "Frontend {$type} exceeds performance budget. Consider optimization.";
                }
            }
        }

        // Cache recommendations
        if (isset($results['cache']['hit_ratio_improvement'])) {
            $hitRatio = $results['cache']['hit_ratio_improvement'];
            if ($hitRatio < 80) {
                $recommendations[] = 'Cache hit ratio is below optimal. Review caching strategy.';
            }
        }

        return $recommendations;
    }

    /**
     * Check if optimization was recently run
     */
    protected function wasRecentlyOptimized(): bool
    {
        $lastRun = cache('performance_optimization_last_run');
        if (!$lastRun) {
            return false;
        }

        $threshold = now()->subHours(6); // Don't run more than once every 6 hours
        return $lastRun > $threshold;
    }

    /**
     * Record optimization run
     */
    protected function recordOptimizationRun(string $type, array $results, float $duration): void
    {
        cache(['performance_optimization_last_run' => now()], now()->addDay());

        // Store optimization history
        $history = cache('performance_optimization_history', []);
        $history[] = [
            'timestamp' => now()->toISOString(),
            'type' => $type,
            'duration' => $duration,
            'success' => !isset($results['error']),
        ];

        // Keep only last 10 runs
        $history = array_slice($history, -10);
        cache(['performance_optimization_history' => $history], now()->addWeek());
    }
}