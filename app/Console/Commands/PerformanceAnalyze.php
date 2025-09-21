<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Performance\PerformanceAnalyzer;
use App\Services\Performance\QueryOptimizer;
use App\Services\Performance\PerformanceDashboard;
use App\Services\Performance\MetricsCollector;

/**
 * Console command for detailed performance analysis and reporting
 */
class PerformanceAnalyze extends Command
{
    protected $signature = 'performance:analyze
                          {--period=24h : Analysis period (1h, 24h, 7d, 30d)}
                          {--type=full : Analysis type (full, database, api, frontend)}
                          {--export : Export detailed report}
                          {--recommendations : Include optimization recommendations}';

    protected $description = 'Analyze system performance and generate detailed reports';

    protected PerformanceAnalyzer $analyzer;
    protected QueryOptimizer $queryOptimizer;
    protected PerformanceDashboard $dashboard;
    protected MetricsCollector $collector;

    public function __construct(
        PerformanceAnalyzer $analyzer,
        QueryOptimizer $queryOptimizer,
        PerformanceDashboard $dashboard,
        MetricsCollector $collector
    ) {
        parent::__construct();
        $this->analyzer = $analyzer;
        $this->queryOptimizer = $queryOptimizer;
        $this->dashboard = $dashboard;
        $this->collector = $collector;
    }

    public function handle(): int
    {
        $period = $this->option('period');
        $type = $this->option('type');
        $export = $this->option('export');
        $includeRecommendations = $this->option('recommendations');

        $this->info('🔍 Performance Analysis System');
        $this->line("Analyzing performance for period: {$period}");
        $this->newLine();

        try {
            $startTime = microtime(true);
            $analysisResults = [];

            switch ($type) {
                case 'database':
                    $analysisResults = $this->analyzeDatabasePerformance();
                    break;

                case 'api':
                    $analysisResults = $this->analyzeApiPerformance($period);
                    break;

                case 'frontend':
                    $analysisResults = $this->analyzeFrontendPerformance($period);
                    break;

                case 'full':
                default:
                    $analysisResults = $this->performFullAnalysis($period);
                    break;
            }

            $duration = round(microtime(true) - $startTime, 2);

            // Display analysis results
            $this->displayAnalysisResults($analysisResults, $type);

            // Include recommendations if requested
            if ($includeRecommendations) {
                $this->generateAndDisplayRecommendations($analysisResults);
            }

            // Export if requested
            if ($export) {
                $this->exportAnalysisReport($analysisResults, $type, $period, $duration);
            }

            $this->newLine();
            $this->info("✅ Analysis completed in {$duration}s");

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error('❌ Performance analysis failed: ' . $e->getMessage());
            $this->line('Stack trace:');
            $this->line($e->getTraceAsString());
            return self::FAILURE;
        }
    }

    /**
     * Perform comprehensive performance analysis
     */
    protected function performFullAnalysis(string $period): array
    {
        $this->info('🔍 Running Full Performance Analysis');
        $this->newLine();

        $results = [];

        // Overall system performance
        $this->task('Analyzing system performance', function () use (&$results, $period) {
            $results['system'] = $this->analyzer->analyzeSystemPerformance($period);
        });

        // API performance analysis
        $this->task('Analyzing API performance', function () use (&$results, $period) {
            $results['api'] = $this->analyzeApiPerformance($period);
        });

        // Database performance analysis
        $this->task('Analyzing database performance', function () use (&$results) {
            $results['database'] = $this->analyzeDatabasePerformance();
        });

        // Frontend performance analysis
        $this->task('Analyzing frontend performance', function () use (&$results, $period) {
            $results['frontend'] = $this->analyzeFrontendPerformance($period);
        });

        // Business metrics analysis
        $this->task('Analyzing business metrics', function () use (&$results, $period) {
            $results['business'] = $this->analyzeBusinessMetrics($period);
        });

        // Capacity analysis
        $this->task('Analyzing capacity trends', function () use (&$results, $period) {
            $results['capacity'] = $this->analyzeCapacityTrends($period);
        });

        return $results;
    }

    /**
     * Analyze API performance
     */
    protected function analyzeApiPerformance(string $period): array
    {
        $timeRange = $this->parseTimePeriod($period);

        $metrics = $this->collector->getMetrics([
            'type' => 'request_performance',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        if (empty($metrics)) {
            return ['status' => 'no_data', 'message' => 'No API metrics found for the specified period'];
        }

        $requests = collect($metrics);

        $analysis = [
            'total_requests' => $requests->count(),
            'time_period' => $period,
            'response_times' => $this->analyzeResponseTimes($requests),
            'error_analysis' => $this->analyzeErrors($requests),
            'endpoint_performance' => $this->analyzeEndpointPerformance($requests),
            'traffic_patterns' => $this->analyzeTrafficPatterns($requests),
            'performance_trends' => $this->analyzePerformanceTrends($requests, $timeRange),
        ];

        return $analysis;
    }

    /**
     * Analyze database performance
     */
    protected function analyzeDatabasePerformance(): array
    {
        $this->line('🗄️ Analyzing Database Performance...');

        $queryAnalysis = $this->queryOptimizer->optimizeQueries();

        $connectionMetrics = $this->analyzer->analyzeConnectionPool();
        $resourceUsage = $this->analyzer->analyzeDatabaseResourceUsage();
        $slowQueries = $this->analyzer->identifySlowQueries();

        return [
            'query_optimization' => $queryAnalysis,
            'connection_metrics' => $connectionMetrics,
            'resource_usage' => $resourceUsage,
            'slow_queries' => $slowQueries,
            'recommendations' => $this->generateDatabaseRecommendations($queryAnalysis),
        ];
    }

    /**
     * Analyze frontend performance
     */
    protected function analyzeFrontendPerformance(string $period): array
    {
        $timeRange = $this->parseTimePeriod($period);

        $webVitalsMetrics = $this->collector->getMetrics([
            'type' => 'web_vitals_approximation',
            'since' => $timeRange['start'],
            'until' => $timeRange['end'],
        ]);

        $bundleAnalysis = $this->analyzer->analyzeBundlePerformance();
        $cacheAnalysis = $this->analyzer->analyzeBrowserCaching();

        return [
            'web_vitals' => $this->analyzeWebVitals(collect($webVitalsMetrics)),
            'bundle_performance' => $bundleAnalysis,
            'caching_effectiveness' => $cacheAnalysis,
            'resource_loading' => $this->analyzeResourceLoading(),
            'user_experience' => $this->analyzeUserExperience(collect($webVitalsMetrics)),
        ];
    }

    /**
     * Analyze business metrics
     */
    protected function analyzeBusinessMetrics(string $period): array
    {
        $timeRange = $this->parseTimePeriod($period);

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
            'booking_performance' => $this->analyzeBookingPerformance(collect($bookingMetrics)),
            'availability_performance' => $this->analyzeAvailabilityPerformance(collect($availabilityMetrics)),
            'conversion_analysis' => $this->analyzeConversionMetrics($timeRange),
            'customer_experience' => $this->analyzeCustomerExperience($timeRange),
        ];
    }

    /**
     * Analyze capacity trends
     */
    protected function analyzeCapacityTrends(string $period): array
    {
        $timeRange = $this->parseTimePeriod($period);

        return [
            'load_trends' => $this->analyzeLoadTrends($timeRange),
            'resource_utilization' => $this->analyzeResourceUtilization($timeRange),
            'scaling_recommendations' => $this->generateScalingRecommendations($timeRange),
            'capacity_forecasting' => $this->forecastCapacityNeeds($timeRange),
        ];
    }

    /**
     * Display analysis results
     */
    protected function displayAnalysisResults(array $results, string $type): void
    {
        $this->newLine();
        $this->info('📊 Analysis Results');
        $this->line(str_repeat('=', 60));

        foreach ($results as $category => $data) {
            $this->displayCategoryAnalysis($category, $data);
        }
    }

    /**
     * Display category-specific analysis
     */
    protected function displayCategoryAnalysis(string $category, array $data): void
    {
        $this->newLine();
        $this->line("📋 " . ucwords(str_replace('_', ' ', $category)) . " Analysis:");

        if (isset($data['status']) && $data['status'] === 'no_data') {
            $this->warn("  ⚠️ " . ($data['message'] ?? 'No data available'));
            return;
        }

        switch ($category) {
            case 'api':
                $this->displayApiAnalysis($data);
                break;
            case 'database':
                $this->displayDatabaseAnalysis($data);
                break;
            case 'frontend':
                $this->displayFrontendAnalysis($data);
                break;
            case 'business':
                $this->displayBusinessAnalysis($data);
                break;
            case 'capacity':
                $this->displayCapacityAnalysis($data);
                break;
            default:
                $this->displayGenericAnalysis($data);
                break;
        }
    }

    /**
     * Display API analysis results
     */
    protected function displayApiAnalysis(array $data): void
    {
        if (isset($data['total_requests'])) {
            $this->line("  📊 Total Requests: " . number_format($data['total_requests']));
        }

        if (isset($data['response_times'])) {
            $rt = $data['response_times'];
            $this->line("  ⏱️ Response Times:");
            $this->line("    Average: " . round($rt['avg'] ?? 0, 2) . "ms");
            $this->line("    P95: " . round($rt['p95'] ?? 0, 2) . "ms");
            $this->line("    P99: " . round($rt['p99'] ?? 0, 2) . "ms");
        }

        if (isset($data['error_analysis'])) {
            $errors = $data['error_analysis'];
            $this->line("  ❌ Error Rate: " . round($errors['error_rate'] ?? 0, 2) . "%");

            if (isset($errors['top_errors'])) {
                $this->line("  🔝 Top Error Routes:");
                foreach (array_slice($errors['top_errors'], 0, 3) as $route => $count) {
                    $this->line("    {$route}: {$count} errors");
                }
            }
        }

        if (isset($data['endpoint_performance'])) {
            $slowest = array_slice($data['endpoint_performance'], 0, 3);
            $this->line("  🐌 Slowest Endpoints:");
            foreach ($slowest as $endpoint) {
                $route = $endpoint['route'] ?? 'unknown';
                $avgTime = round($endpoint['avg_response_time'] ?? 0, 2);
                $this->line("    {$route}: {$avgTime}ms avg");
            }
        }
    }

    /**
     * Display database analysis results
     */
    protected function displayDatabaseAnalysis(array $data): void
    {
        if (isset($data['slow_queries'])) {
            $slowQueryCount = count($data['slow_queries']);
            $this->line("  🐌 Slow Queries Identified: {$slowQueryCount}");
        }

        if (isset($data['query_optimization']['missing_indexes'])) {
            $indexCount = count($data['query_optimization']['missing_indexes']);
            $this->line("  📊 Missing Index Recommendations: {$indexCount}");
        }

        if (isset($data['connection_metrics'])) {
            $connMetrics = $data['connection_metrics'];
            $this->line("  🔗 Connection Pool Usage: " . ($connMetrics['utilization'] ?? 0) . "%");
        }

        if (isset($data['resource_usage'])) {
            $resources = $data['resource_usage'];
            if (isset($resources['cpu_usage'])) {
                $this->line("  💻 Database CPU Usage: " . round($resources['cpu_usage'], 2) . "%");
            }
            if (isset($resources['memory_usage'])) {
                $this->line("  🧠 Database Memory Usage: " . round($resources['memory_usage'], 2) . "%");
            }
        }
    }

    /**
     * Display frontend analysis results
     */
    protected function displayFrontendAnalysis(array $data): void
    {
        if (isset($data['web_vitals'])) {
            $vitals = $data['web_vitals'];
            $this->line("  🚀 Web Vitals:");
            if (isset($vitals['lcp'])) {
                $lcpStatus = $vitals['lcp'] <= 2500 ? '✅' : '❌';
                $this->line("    {$lcpStatus} LCP: " . round($vitals['lcp'], 2) . "ms");
            }
            if (isset($vitals['fid'])) {
                $fidStatus = $vitals['fid'] <= 100 ? '✅' : '❌';
                $this->line("    {$fidStatus} FID: " . round($vitals['fid'], 2) . "ms");
            }
            if (isset($vitals['cls'])) {
                $clsStatus = $vitals['cls'] <= 0.1 ? '✅' : '❌';
                $this->line("    {$clsStatus} CLS: " . round($vitals['cls'], 3));
            }
        }

        if (isset($data['bundle_performance'])) {
            $bundle = $data['bundle_performance'];
            if (isset($bundle['total_size_kb'])) {
                $this->line("  📦 Bundle Size: " . round($bundle['total_size_kb'], 2) . " KB");
            }
        }

        if (isset($data['caching_effectiveness'])) {
            $cache = $data['caching_effectiveness'];
            if (isset($cache['hit_ratio'])) {
                $this->line("  🗄️ Cache Hit Ratio: " . round($cache['hit_ratio'], 2) . "%");
            }
        }
    }

    /**
     * Display business analysis results
     */
    protected function displayBusinessAnalysis(array $data): void
    {
        if (isset($data['booking_performance'])) {
            $booking = $data['booking_performance'];
            if (isset($booking['avg_creation_time'])) {
                $this->line("  📅 Avg Booking Creation: " . round($booking['avg_creation_time'], 2) . "ms");
            }
            if (isset($booking['success_rate'])) {
                $this->line("  ✅ Booking Success Rate: " . round($booking['success_rate'], 2) . "%");
            }
        }

        if (isset($data['availability_performance'])) {
            $avail = $data['availability_performance'];
            if (isset($avail['avg_generation_time'])) {
                $this->line("  🗓️ Avg Availability Generation: " . round($avail['avg_generation_time'], 2) . "ms");
            }
        }

        if (isset($data['conversion_analysis'])) {
            $conversion = $data['conversion_analysis'];
            if (isset($conversion['booking_conversion_rate'])) {
                $this->line("  💰 Booking Conversion Rate: " . round($conversion['booking_conversion_rate'], 2) . "%");
            }
        }
    }

    /**
     * Display capacity analysis results
     */
    protected function displayCapacityAnalysis(array $data): void
    {
        if (isset($data['load_trends'])) {
            $load = $data['load_trends'];
            if (isset($load['peak_requests_per_minute'])) {
                $this->line("  📈 Peak Load: " . round($load['peak_requests_per_minute'], 2) . " req/min");
            }
            if (isset($load['avg_requests_per_minute'])) {
                $this->line("  📊 Average Load: " . round($load['avg_requests_per_minute'], 2) . " req/min");
            }
        }

        if (isset($data['resource_utilization'])) {
            $resources = $data['resource_utilization'];
            if (isset($resources['peak_memory_usage'])) {
                $this->line("  🧠 Peak Memory: " . round($resources['peak_memory_usage'], 2) . "%");
            }
            if (isset($resources['peak_cpu_usage'])) {
                $this->line("  💻 Peak CPU: " . round($resources['peak_cpu_usage'], 2) . "%");
            }
        }

        if (isset($data['scaling_recommendations'])) {
            $this->line("  🔧 Scaling Recommendations:");
            foreach ($data['scaling_recommendations'] as $recommendation) {
                $this->line("    • {$recommendation}");
            }
        }
    }

    /**
     * Display generic analysis results
     */
    protected function displayGenericAnalysis(array $data): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $this->line("  📋 " . ucwords(str_replace('_', ' ', $key)) . ":");
                foreach ($value as $subKey => $subValue) {
                    if (!is_array($subValue)) {
                        $this->line("    {$subKey}: {$subValue}");
                    }
                }
            } else {
                $this->line("  ✅ " . ucwords(str_replace('_', ' ', $key)) . ": {$value}");
            }
        }
    }

    /**
     * Generate and display recommendations
     */
    protected function generateAndDisplayRecommendations(array $analysisResults): void
    {
        $this->newLine();
        $this->info('💡 Performance Recommendations');
        $this->line(str_repeat('=', 60));

        $recommendations = $this->analyzer->generateRecommendations($analysisResults);

        if (empty($recommendations)) {
            $this->info('✅ No specific recommendations at this time. System is performing well.');
            return;
        }

        foreach ($recommendations as $category => $categoryRecs) {
            $this->newLine();
            $this->line("📋 " . ucwords(str_replace('_', ' ', $category)) . ":");

            foreach ($categoryRecs as $rec) {
                $priority = $rec['priority'] ?? 'medium';
                $priorityIcon = match($priority) {
                    'critical' => '🔴',
                    'high' => '🟠',
                    'medium' => '🟡',
                    'low' => '🟢',
                    default => '⚪'
                };

                $this->line("  {$priorityIcon} {$rec['title']} ({$priority} priority)");
                if (isset($rec['description'])) {
                    $this->line("    📝 {$rec['description']}");
                }
                if (isset($rec['impact'])) {
                    $this->line("    📊 Impact: {$rec['impact']}");
                }
                if (isset($rec['effort'])) {
                    $this->line("    ⏱️ Effort: {$rec['effort']}");
                }
            }
        }
    }

    /**
     * Export detailed analysis report
     */
    protected function exportAnalysisReport(array $results, string $type, string $period, float $duration): void
    {
        $reportData = [
            'analysis_type' => $type,
            'period' => $period,
            'generated_at' => now()->toISOString(),
            'analysis_duration_seconds' => $duration,
            'results' => $results,
            'summary' => $this->generateAnalysisSummary($results),
            'metadata' => [
                'platform' => 'Firmafrisør Booking Platform',
                'version' => config('app.version', '1.0.0'),
                'environment' => config('app.env'),
            ],
        ];

        $filename = "performance_analysis_{$type}_{$period}_" . date('Y-m-d_H-i-s') . '.json';
        $filepath = storage_path("logs/{$filename}");

        file_put_contents($filepath, json_encode($reportData, JSON_PRETTY_PRINT));

        $this->newLine();
        $this->info("📄 Detailed analysis report exported to: {$filepath}");

        // Also create a summary CSV for quick viewing
        $this->exportSummaryCsv($results, $type, $period);
    }

    /**
     * Export summary CSV
     */
    protected function exportSummaryCsv(array $results, string $type, string $period): void
    {
        $csvData = $this->extractKeyMetricsForCsv($results);

        $filename = "performance_summary_{$type}_{$period}_" . date('Y-m-d_H-i-s') . '.csv';
        $filepath = storage_path("logs/{$filename}");

        $fp = fopen($filepath, 'w');

        // Write headers
        if (!empty($csvData)) {
            fputcsv($fp, array_keys($csvData[0]));

            // Write data
            foreach ($csvData as $row) {
                fputcsv($fp, $row);
            }
        }

        fclose($fp);

        $this->info("📊 Summary CSV exported to: {$filepath}");
    }

    // Helper methods for analysis
    protected function parseTimePeriod(string $period): array
    {
        $now = now();

        return match($period) {
            '1h' => ['start' => $now->copy()->subHour(), 'end' => $now],
            '24h' => ['start' => $now->copy()->subDay(), 'end' => $now],
            '7d' => ['start' => $now->copy()->subWeek(), 'end' => $now],
            '30d' => ['start' => $now->copy()->subMonth(), 'end' => $now],
            default => ['start' => $now->copy()->subDay(), 'end' => $now],
        };
    }

    // Additional analysis methods would be implemented here
    protected function analyzeResponseTimes($requests): array { return []; }
    protected function analyzeErrors($requests): array { return []; }
    protected function analyzeEndpointPerformance($requests): array { return []; }
    protected function analyzeTrafficPatterns($requests): array { return []; }
    protected function analyzePerformanceTrends($requests, $timeRange): array { return []; }
    protected function analyzeWebVitals($metrics): array { return []; }
    protected function analyzeResourceLoading(): array { return []; }
    protected function analyzeUserExperience($metrics): array { return []; }
    protected function analyzeBookingPerformance($metrics): array { return []; }
    protected function analyzeAvailabilityPerformance($metrics): array { return []; }
    protected function analyzeConversionMetrics($timeRange): array { return []; }
    protected function analyzeCustomerExperience($timeRange): array { return []; }
    protected function analyzeLoadTrends($timeRange): array { return []; }
    protected function analyzeResourceUtilization($timeRange): array { return []; }
    protected function generateScalingRecommendations($timeRange): array { return []; }
    protected function forecastCapacityNeeds($timeRange): array { return []; }
    protected function generateDatabaseRecommendations($queryAnalysis): array { return []; }
    protected function generateAnalysisSummary($results): array { return []; }
    protected function extractKeyMetricsForCsv($results): array { return []; }
}