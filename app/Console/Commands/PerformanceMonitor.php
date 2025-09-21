<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Performance\PerformanceMonitor;
use App\Services\Performance\LoadTester;
use App\Services\Performance\PerformanceDashboard;

/**
 * Console command for performance monitoring and health checks
 */
class PerformanceMonitorCommand extends Command
{
    protected $signature = 'performance:monitor
                          {--check=health : Type of check (health, load-test, dashboard)}
                          {--duration=300 : Duration for load test in seconds}
                          {--users=10 : Number of concurrent users for load test}
                          {--export : Export results to file}';

    protected $description = 'Monitor system performance and run health checks';

    protected PerformanceMonitor $monitor;
    protected LoadTester $loadTester;
    protected PerformanceDashboard $dashboard;

    public function __construct(
        PerformanceMonitor $monitor,
        LoadTester $loadTester,
        PerformanceDashboard $dashboard
    ) {
        parent::__construct();
        $this->monitor = $monitor;
        $this->loadTester = $loadTester;
        $this->dashboard = $dashboard;
    }

    public function handle(): int
    {
        $check = $this->option('check');
        $export = $this->option('export');

        $this->info('📊 Performance Monitoring System');
        $this->newLine();

        if (!config('performance.enabled')) {
            $this->error('Performance monitoring is disabled in configuration');
            return self::FAILURE;
        }

        try {
            $results = [];

            switch ($check) {
                case 'health':
                    $results = $this->runHealthCheck();
                    break;

                case 'load-test':
                    $results = $this->runLoadTest();
                    break;

                case 'dashboard':
                    $results = $this->displayDashboard();
                    break;

                default:
                    $this->error("Unknown check type: {$check}");
                    return self::FAILURE;
            }

            if ($export && !empty($results)) {
                $this->exportResults($results, $check);
            }

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error('❌ Performance monitoring failed: ' . $e->getMessage());
            $this->line('Stack trace:');
            $this->line($e->getTraceAsString());
            return self::FAILURE;
        }
    }

    /**
     * Run comprehensive health check
     */
    protected function runHealthCheck(): array
    {
        $this->info('🏥 Running System Health Check');
        $this->newLine();

        $healthData = [];

        // System health overview
        $this->task('Checking system health', function () use (&$healthData) {
            $healthData = $this->monitor->getSystemHealth();
        });

        $this->displayHealthResults($healthData);

        // Performance metrics
        $this->newLine();
        $this->info('📈 Current Performance Metrics:');

        $metrics = $this->monitor->getCurrentMetrics();
        $this->displayMetricsTable($metrics);

        // Resource usage
        $this->newLine();
        $this->info('💻 Resource Usage:');

        $resources = $this->monitor->getResourceUsage();
        $this->displayResourceUsage($resources);

        // Active alerts
        $alerts = $this->monitor->getActiveAlerts();
        if (!empty($alerts)) {
            $this->newLine();
            $this->warn('⚠️ Active Alerts:');
            $this->displayAlerts($alerts);
        } else {
            $this->newLine();
            $this->info('✅ No active alerts');
        }

        return [
            'health' => $healthData,
            'metrics' => $metrics,
            'resources' => $resources,
            'alerts' => $alerts,
            'timestamp' => now()->toISOString(),
        ];
    }

    /**
     * Run load test
     */
    protected function runLoadTest(): array
    {
        $duration = (int) $this->option('duration');
        $users = (int) $this->option('users');

        $this->info("🧪 Running Load Test ({$users} users, {$duration}s duration)");
        $this->newLine();

        if (!config('performance.load_testing.enabled')) {
            $this->warn('Load testing is disabled in configuration');
            return [];
        }

        $config = [
            'max_users' => $users,
            'test_duration' => $duration,
            'ramp_up_time' => min(60, $duration / 5), // 20% of duration for ramp-up
        ];

        $progressBar = $this->output->createProgressBar($duration);
        $progressBar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% %memory:6s%');
        $progressBar->start();

        $results = [];

        $this->task('Executing load test', function () use (&$results, $config, $progressBar, $duration) {
            // Simulate progress updates
            $startTime = time();

            $results = $this->loadTester->runLoadTest($config);

            // Update progress bar to completion
            $progressBar->setProgress($duration);
        });

        $progressBar->finish();
        $this->newLine(2);

        $this->displayLoadTestResults($results);

        return $results;
    }

    /**
     * Display performance dashboard
     */
    protected function displayDashboard(): array
    {
        $this->info('📊 Performance Dashboard');
        $this->newLine();

        // Real-time dashboard
        $realtimeData = $this->dashboard->getRealtimeDashboard();
        $this->displayRealtimeDashboard($realtimeData);

        // Historical trends
        $this->newLine();
        $this->info('📈 24-Hour Trends:');

        $trends = $this->dashboard->getHistoricalTrends('24h');
        $this->displayTrends($trends);

        return [
            'realtime' => $realtimeData,
            'trends' => $trends,
            'timestamp' => now()->toISOString(),
        ];
    }

    /**
     * Display health check results
     */
    protected function displayHealthResults(array $healthData): void
    {
        $overallScore = $healthData['score'] ?? 0;
        $overallStatus = $healthData['overall_status'] ?? 'unknown';

        $statusIcon = match($overallStatus) {
            'healthy' => '✅',
            'warning' => '⚠️',
            'degraded' => '🔶',
            'critical' => '❌',
            default => '❓'
        };

        $this->line("{$statusIcon} Overall Health: {$overallStatus} (Score: {$overallScore}/100)");
        $this->newLine();

        if (isset($healthData['components'])) {
            $headers = ['Component', 'Status', 'Details'];
            $rows = [];

            foreach ($healthData['components'] as $component => $data) {
                $status = $data['status'] ?? 'unknown';
                $statusIcon = match($status) {
                    'healthy' => '✅',
                    'warning' => '⚠️',
                    'degraded' => '🔶',
                    'critical' => '❌',
                    default => '❓'
                };

                $details = [];
                foreach ($data as $key => $value) {
                    if ($key !== 'status') {
                        $details[] = "{$key}: {$value}";
                    }
                }

                $rows[] = [
                    ucfirst($component),
                    "{$statusIcon} {$status}",
                    implode(', ', $details)
                ];
            }

            $this->table($headers, $rows);
        }
    }

    /**
     * Display current metrics in a table
     */
    protected function displayMetricsTable(array $metrics): void
    {
        $headers = ['Metric', 'Value', 'Status'];
        $rows = [];

        $targets = config('performance.targets.api', []);

        foreach ($metrics as $key => $value) {
            $displayValue = is_numeric($value) ? round($value, 2) : $value;
            $unit = $this->getMetricUnit($key);

            $status = '✅ Good';

            // Check against targets
            if (isset($targets[$key]) && is_numeric($value)) {
                $target = $targets[$key];
                if ($value > $target) {
                    $status = '❌ Above target';
                } elseif ($value > $target * 0.8) {
                    $status = '⚠️ Near target';
                }
            }

            $rows[] = [
                ucwords(str_replace('_', ' ', $key)),
                "{$displayValue}{$unit}",
                $status
            ];
        }

        $this->table($headers, $rows);
    }

    /**
     * Display resource usage
     */
    protected function displayResourceUsage(array $resources): void
    {
        foreach ($resources as $resource => $data) {
            if (is_array($data)) {
                $this->line("📊 " . ucwords(str_replace('_', ' ', $resource)) . ":");
                foreach ($data as $key => $value) {
                    $this->line("  {$key}: {$value}");
                }
            } else {
                $this->line("📊 " . ucwords(str_replace('_', ' ', $resource)) . ": {$data}");
            }
        }
    }

    /**
     * Display active alerts
     */
    protected function displayAlerts(array $alerts): void
    {
        $headers = ['Alert', 'Severity', 'Message', 'Time'];
        $rows = [];

        foreach ($alerts as $alert) {
            $severityIcon = match($alert['severity'] ?? 'info') {
                'critical' => '🔴',
                'warning' => '🟡',
                'info' => '🔵',
                default => '⚪'
            };

            $rows[] = [
                $alert['type'] ?? 'Unknown',
                "{$severityIcon} " . ($alert['severity'] ?? 'info'),
                $alert['message'] ?? 'No message',
                $alert['created_at'] ?? 'Unknown'
            ];
        }

        $this->table($headers, $rows);
    }

    /**
     * Display load test results
     */
    protected function displayLoadTestResults(array $results): void
    {
        if (isset($results['error'])) {
            $this->error('Load test failed: ' . $results['error']);
            return;
        }

        $analysis = $results['analysis'] ?? [];

        $this->info('🧪 Load Test Results:');
        $this->newLine();

        // Summary metrics
        $headers = ['Metric', 'Value'];
        $rows = [
            ['Total Requests', $analysis['total_requests'] ?? 0],
            ['Successful Requests', $analysis['successful_requests'] ?? 0],
            ['Failed Requests', $analysis['failed_requests'] ?? 0],
            ['Success Rate', ($analysis['success_rate'] ?? 0) . '%'],
            ['Error Rate', ($analysis['error_rate'] ?? 0) . '%'],
        ];

        if (isset($analysis['response_times'])) {
            $responseTimes = $analysis['response_times'];
            $rows[] = ['Avg Response Time', round($responseTimes['avg'] ?? 0, 2) . 'ms'];
            $rows[] = ['P95 Response Time', round($responseTimes['p95'] ?? 0, 2) . 'ms'];
            $rows[] = ['P99 Response Time', round($responseTimes['p99'] ?? 0, 2) . 'ms'];
            $rows[] = ['Max Response Time', round($responseTimes['max'] ?? 0, 2) . 'ms'];
        }

        $this->table($headers, $rows);

        // Performance assessment
        if (isset($analysis['performance_assessment'])) {
            $assessment = $analysis['performance_assessment'];
            $this->newLine();
            $this->line("📊 Performance Grade: {$assessment['grade']} (Score: {$assessment['score']}/100)");

            if (!empty($assessment['issues'])) {
                $this->warn('Issues identified:');
                foreach ($assessment['issues'] as $issue) {
                    $this->line("  • {$issue}");
                }
            }
        }

        // Recommendations
        if (isset($results['recommendations']) && !empty($results['recommendations'])) {
            $this->newLine();
            $this->info('💡 Recommendations:');
            foreach ($results['recommendations'] as $rec) {
                $priority = $rec['priority'] ?? 'medium';
                $priorityIcon = match($priority) {
                    'critical' => '🔴',
                    'high' => '🟠',
                    'medium' => '🟡',
                    'low' => '🟢',
                    default => '⚪'
                };

                $this->line("{$priorityIcon} {$rec['issue']} ({$rec['category']})");
                if (isset($rec['actions'])) {
                    foreach ($rec['actions'] as $action) {
                        $this->line("    - {$action}");
                    }
                }
            }
        }
    }

    /**
     * Display real-time dashboard
     */
    protected function displayRealtimeDashboard(array $data): void
    {
        // System health
        if (isset($data['system_health'])) {
            $health = $data['system_health'];
            $this->line("🏥 System Health: {$health['overall_status']} ({$health['score']}/100)");
        }

        // Current metrics
        if (isset($data['current_metrics'])) {
            $this->newLine();
            $this->displayMetricsTable($data['current_metrics']);
        }

        // Top slow endpoints
        if (isset($data['top_slow_endpoints']) && !empty($data['top_slow_endpoints'])) {
            $this->newLine();
            $this->info('🐌 Slowest Endpoints:');

            $headers = ['Route', 'Avg Time (ms)', 'Requests', 'Errors'];
            $rows = [];

            foreach ($data['top_slow_endpoints'] as $endpoint) {
                $rows[] = [
                    $endpoint['route'] ?? 'Unknown',
                    $endpoint['avg_response_time'] ?? 0,
                    $endpoint['request_count'] ?? 0,
                    $endpoint['error_count'] ?? 0,
                ];
            }

            $this->table($headers, $rows);
        }
    }

    /**
     * Display historical trends
     */
    protected function displayTrends(array $trends): void
    {
        // This would display trend data in a simplified text format
        // In a real implementation, you might generate ASCII charts or export to a web dashboard

        foreach ($trends as $trendType => $trendData) {
            if (!empty($trendData) && $trendType !== 'period' && $trendType !== 'generated_at') {
                $this->line("📈 " . ucwords(str_replace('_', ' ', $trendType)) . ":");

                if (is_array($trendData)) {
                    $values = array_values($trendData);
                    $avg = array_sum($values) / count($values);
                    $min = min($values);
                    $max = max($values);

                    $this->line("  Average: " . round($avg, 2));
                    $this->line("  Range: " . round($min, 2) . " - " . round($max, 2));
                }
            }
        }
    }

    /**
     * Export results to file
     */
    protected function exportResults(array $results, string $checkType): void
    {
        $filename = "performance_{$checkType}_" . date('Y-m-d_H-i-s') . '.json';
        $filepath = storage_path("logs/{$filename}");

        file_put_contents($filepath, json_encode($results, JSON_PRETTY_PRINT));

        $this->info("📄 Results exported to: {$filepath}");
    }

    /**
     * Get appropriate unit for metric
     */
    protected function getMetricUnit(string $metric): string
    {
        return match (true) {
            str_contains($metric, 'time') => 'ms',
            str_contains($metric, 'rate') => '%',
            str_contains($metric, 'per_minute') => '/min',
            str_contains($metric, 'users') => '',
            default => ''
        };
    }
}