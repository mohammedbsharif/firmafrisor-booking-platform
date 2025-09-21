<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

/**
 * Automated performance monitoring scheduler
 */
class PerformanceScheduler extends Command
{
    protected $signature = 'performance:schedule
                          {--task=all : Specific task to run (all, monitor, optimize, analyze)}
                          {--force : Force execution even if recently run}';

    protected $description = 'Run scheduled performance monitoring and optimization tasks';

    public function handle(): int
    {
        $task = $this->option('task');
        $force = $this->option('force');

        $this->info('⏰ Performance Scheduler');
        $this->newLine();

        if (!config('performance.enabled')) {
            $this->error('Performance monitoring is disabled');
            return self::FAILURE;
        }

        try {
            switch ($task) {
                case 'monitor':
                    return $this->runMonitoringTasks($force);

                case 'optimize':
                    return $this->runOptimizationTasks($force);

                case 'analyze':
                    return $this->runAnalysisTasks($force);

                case 'all':
                default:
                    return $this->runAllTasks($force);
            }

        } catch (\Exception $e) {
            $this->error('❌ Scheduler failed: ' . $e->getMessage());
            Log::error('Performance scheduler failed', [
                'task' => $task,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return self::FAILURE;
        }
    }

    /**
     * Run all scheduled tasks
     */
    protected function runAllTasks(bool $force): int
    {
        $results = [];

        // Morning optimization (if configured)
        if ($this->shouldRunTask('daily_optimization', $force)) {
            $results['optimization'] = $this->runOptimizationTasks($force);
        }

        // Continuous monitoring
        if ($this->shouldRunTask('monitoring', $force)) {
            $results['monitoring'] = $this->runMonitoringTasks($force);
        }

        // Weekly analysis (if configured)
        if ($this->shouldRunTask('weekly_analysis', $force)) {
            $results['analysis'] = $this->runAnalysisTasks($force);
        }

        // Load testing (if configured and enabled)
        if ($this->shouldRunTask('load_testing', $force) && config('performance.load_testing.enabled')) {
            $results['load_testing'] = $this->runLoadTesting($force);
        }

        $this->displaySchedulerSummary($results);

        return self::SUCCESS;
    }

    /**
     * Run monitoring tasks
     */
    protected function runMonitoringTasks(bool $force): int
    {
        $this->info('🔍 Running Monitoring Tasks');

        $tasks = [
            'health_check' => ['frequency' => 300, 'command' => 'performance:monitor --check=health'],
            'metrics_collection' => ['frequency' => 60, 'command' => 'performance:collect-metrics'],
            'alert_check' => ['frequency' => 120, 'command' => 'performance:check-alerts'],
        ];

        $results = [];

        foreach ($tasks as $taskName => $config) {
            if ($force || $this->shouldRunByFrequency($taskName, $config['frequency'])) {
                $this->line("  ▶️ Running {$taskName}...");

                $exitCode = Artisan::call($config['command']);
                $results[$taskName] = [
                    'exit_code' => $exitCode,
                    'output' => Artisan::output(),
                    'timestamp' => now()->toISOString(),
                ];

                $this->recordTaskExecution($taskName);

                if ($exitCode === 0) {
                    $this->line("    ✅ {$taskName} completed successfully");
                } else {
                    $this->line("    ❌ {$taskName} failed");
                }
            } else {
                $this->line("  ⏭️ Skipping {$taskName} (recently executed)");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Run optimization tasks
     */
    protected function runOptimizationTasks(bool $force): int
    {
        $this->info('⚡ Running Optimization Tasks');

        $tasks = [
            'daily_optimization' => [
                'frequency' => 86400, // Daily
                'command' => 'performance:optimize --type=all',
                'conditions' => ['low_traffic_period'],
            ],
            'cache_warming' => [
                'frequency' => 3600, // Hourly
                'command' => 'performance:optimize --type=cache',
            ],
            'database_maintenance' => [
                'frequency' => 604800, // Weekly
                'command' => 'performance:optimize --type=database',
                'conditions' => ['maintenance_window'],
            ],
        ];

        $results = [];

        foreach ($tasks as $taskName => $config) {
            $shouldRun = $force || (
                $this->shouldRunByFrequency($taskName, $config['frequency']) &&
                $this->checkTaskConditions($config['conditions'] ?? [])
            );

            if ($shouldRun) {
                $this->line("  ▶️ Running {$taskName}...");

                $exitCode = Artisan::call($config['command']);
                $results[$taskName] = [
                    'exit_code' => $exitCode,
                    'output' => Artisan::output(),
                    'timestamp' => now()->toISOString(),
                ];

                $this->recordTaskExecution($taskName);

                if ($exitCode === 0) {
                    $this->line("    ✅ {$taskName} completed successfully");
                } else {
                    $this->line("    ❌ {$taskName} failed");
                }
            } else {
                $this->line("  ⏭️ Skipping {$taskName} (conditions not met)");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Run analysis tasks
     */
    protected function runAnalysisTasks(bool $force): int
    {
        $this->info('📊 Running Analysis Tasks');

        $tasks = [
            'daily_analysis' => [
                'frequency' => 86400, // Daily
                'command' => 'performance:analyze --period=24h --recommendations',
            ],
            'weekly_analysis' => [
                'frequency' => 604800, // Weekly
                'command' => 'performance:analyze --period=7d --export --recommendations',
            ],
            'monthly_report' => [
                'frequency' => 2592000, // Monthly
                'command' => 'performance:analyze --period=30d --type=full --export --recommendations',
                'conditions' => ['first_of_month'],
            ],
        ];

        $results = [];

        foreach ($tasks as $taskName => $config) {
            $shouldRun = $force || (
                $this->shouldRunByFrequency($taskName, $config['frequency']) &&
                $this->checkTaskConditions($config['conditions'] ?? [])
            );

            if ($shouldRun) {
                $this->line("  ▶️ Running {$taskName}...");

                $exitCode = Artisan::call($config['command']);
                $results[$taskName] = [
                    'exit_code' => $exitCode,
                    'output' => Artisan::output(),
                    'timestamp' => now()->toISOString(),
                ];

                $this->recordTaskExecution($taskName);

                if ($exitCode === 0) {
                    $this->line("    ✅ {$taskName} completed successfully");
                } else {
                    $this->line("    ❌ {$taskName} failed");
                }
            } else {
                $this->line("  ⏭️ Skipping {$taskName} (conditions not met)");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Run load testing tasks
     */
    protected function runLoadTesting(bool $force): int
    {
        $this->info('🧪 Running Load Testing Tasks');

        if (!config('performance.load_testing.enabled')) {
            $this->warn('Load testing is disabled in configuration');
            return self::SUCCESS;
        }

        $tasks = [
            'weekly_load_test' => [
                'frequency' => 604800, // Weekly
                'command' => 'performance:monitor --check=load-test --duration=300 --users=20',
                'conditions' => ['maintenance_window', 'low_traffic_period'],
            ],
            'capacity_test' => [
                'frequency' => 2592000, // Monthly
                'command' => 'performance:monitor --check=load-test --duration=600 --users=50',
                'conditions' => ['maintenance_window'],
            ],
        ];

        $results = [];

        foreach ($tasks as $taskName => $config) {
            $shouldRun = $force || (
                $this->shouldRunByFrequency($taskName, $config['frequency']) &&
                $this->checkTaskConditions($config['conditions'] ?? [])
            );

            if ($shouldRun) {
                $this->line("  ▶️ Running {$taskName}...");

                $exitCode = Artisan::call($config['command']);
                $results[$taskName] = [
                    'exit_code' => $exitCode,
                    'output' => Artisan::output(),
                    'timestamp' => now()->toISOString(),
                ];

                $this->recordTaskExecution($taskName);

                if ($exitCode === 0) {
                    $this->line("    ✅ {$taskName} completed successfully");
                } else {
                    $this->line("    ❌ {$taskName} failed");
                }
            } else {
                $this->line("  ⏭️ Skipping {$taskName} (conditions not met)");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Check if a task should run based on its schedule
     */
    protected function shouldRunTask(string $taskName, bool $force): bool
    {
        if ($force) {
            return true;
        }

        $lastRun = Cache::get("scheduler_task_last_run_{$taskName}");
        if (!$lastRun) {
            return true;
        }

        $frequency = $this->getTaskFrequency($taskName);
        return $lastRun->addSeconds($frequency) <= now();
    }

    /**
     * Check if a task should run based on frequency
     */
    protected function shouldRunByFrequency(string $taskName, int $frequency): bool
    {
        $lastRun = Cache::get("scheduler_task_last_run_{$taskName}");
        if (!$lastRun) {
            return true;
        }

        return $lastRun->addSeconds($frequency) <= now();
    }

    /**
     * Check task conditions
     */
    protected function checkTaskConditions(array $conditions): bool
    {
        foreach ($conditions as $condition) {
            if (!$this->evaluateCondition($condition)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Evaluate a specific condition
     */
    protected function evaluateCondition(string $condition): bool
    {
        return match($condition) {
            'low_traffic_period' => $this->isLowTrafficPeriod(),
            'maintenance_window' => $this->isMaintenanceWindow(),
            'first_of_month' => now()->day === 1,
            'working_hours' => $this->isWorkingHours(),
            'off_hours' => !$this->isWorkingHours(),
            default => true
        };
    }

    /**
     * Check if current time is low traffic period
     */
    protected function isLowTrafficPeriod(): bool
    {
        $hour = now()->hour;

        // Low traffic: 2 AM - 6 AM (Danish time)
        return $hour >= 2 && $hour < 6;
    }

    /**
     * Check if current time is in maintenance window
     */
    protected function isMaintenanceWindow(): bool
    {
        $hour = now()->hour;
        $dayOfWeek = now()->dayOfWeek;

        // Maintenance window: Sunday 3 AM - 5 AM
        return $dayOfWeek === Carbon::SUNDAY && $hour >= 3 && $hour < 5;
    }

    /**
     * Check if current time is working hours
     */
    protected function isWorkingHours(): bool
    {
        $hour = now()->hour;
        $dayOfWeek = now()->dayOfWeek;

        // Working hours: Monday-Friday 8 AM - 6 PM
        return $dayOfWeek >= Carbon::MONDAY &&
               $dayOfWeek <= Carbon::FRIDAY &&
               $hour >= 8 &&
               $hour < 18;
    }

    /**
     * Get task frequency in seconds
     */
    protected function getTaskFrequency(string $taskName): int
    {
        return match($taskName) {
            'monitoring' => 300, // 5 minutes
            'daily_optimization' => 86400, // 24 hours
            'weekly_analysis' => 604800, // 7 days
            'monthly_report' => 2592000, // 30 days
            default => 3600 // 1 hour default
        };
    }

    /**
     * Record task execution time
     */
    protected function recordTaskExecution(string $taskName): void
    {
        $cacheKey = "scheduler_task_last_run_{$taskName}";
        Cache::put($cacheKey, now(), now()->addWeek());

        // Also record in execution history
        $historyKey = "scheduler_task_history_{$taskName}";
        $history = Cache::get($historyKey, []);

        $history[] = [
            'timestamp' => now()->toISOString(),
            'success' => true,
        ];

        // Keep only last 10 executions
        $history = array_slice($history, -10);
        Cache::put($historyKey, $history, now()->addMonth());
    }

    /**
     * Display scheduler summary
     */
    protected function displaySchedulerSummary(array $results): void
    {
        $this->newLine();
        $this->info('📋 Scheduler Summary');
        $this->line(str_repeat('=', 50));

        $totalTasks = 0;
        $successfulTasks = 0;
        $failedTasks = 0;

        foreach ($results as $category => $categoryResults) {
            $this->newLine();
            $this->line("📂 " . ucfirst($category) . ":");

            if (is_array($categoryResults)) {
                foreach ($categoryResults as $taskName => $taskResult) {
                    $totalTasks++;

                    if (isset($taskResult['exit_code'])) {
                        if ($taskResult['exit_code'] === 0) {
                            $successfulTasks++;
                            $this->line("  ✅ {$taskName}");
                        } else {
                            $failedTasks++;
                            $this->line("  ❌ {$taskName}");
                        }
                    }
                }
            } else {
                // Category result is a single exit code
                $totalTasks++;
                if ($categoryResults === 0) {
                    $successfulTasks++;
                    $this->line("  ✅ {$category}");
                } else {
                    $failedTasks++;
                    $this->line("  ❌ {$category}");
                }
            }
        }

        $this->newLine();
        $this->info("📊 Total Tasks: {$totalTasks}");
        $this->info("✅ Successful: {$successfulTasks}");

        if ($failedTasks > 0) {
            $this->error("❌ Failed: {$failedTasks}");
        }

        // Store scheduler execution summary
        $this->storeSchedulerSummary([
            'timestamp' => now()->toISOString(),
            'total_tasks' => $totalTasks,
            'successful_tasks' => $successfulTasks,
            'failed_tasks' => $failedTasks,
            'results' => $results,
        ]);
    }

    /**
     * Store scheduler execution summary
     */
    protected function storeSchedulerSummary(array $summary): void
    {
        $historyKey = 'scheduler_execution_history';
        $history = Cache::get($historyKey, []);

        $history[] = $summary;

        // Keep only last 50 executions
        $history = array_slice($history, -50);

        Cache::put($historyKey, $history, now()->addMonth());
    }
}