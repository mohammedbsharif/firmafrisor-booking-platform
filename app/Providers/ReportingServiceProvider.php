<?php

namespace App\Providers;

use App\Services\ReportingService;
use App\Services\DataExportService;
use App\Services\AnalyticsService;
use App\Services\VisualizationService;
use App\Services\ScheduledReportService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class ReportingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Register reporting services as singletons for performance
        $this->app->singleton(AnalyticsService::class);
        $this->app->singleton(DataExportService::class);
        $this->app->singleton(VisualizationService::class);

        $this->app->singleton(ReportingService::class, function ($app) {
            return new ReportingService(
                $app->make(DataExportService::class),
                $app->make(AnalyticsService::class)
            );
        });

        $this->app->singleton(ScheduledReportService::class, function ($app) {
            return new ScheduledReportService(
                $app->make(ReportingService::class),
                $app->make(DataExportService::class)
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Register scheduled commands
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);

            // Process scheduled reports every hour
            $schedule->job(\App\Jobs\ProcessScheduledReports::class)
                ->hourly()
                ->withoutOverlapping()
                ->runInBackground();

            // Clean up old export files daily
            $schedule->call(function () {
                $this->app->make(DataExportService::class)->cleanupOldExports(7);
            })
            ->daily()
            ->at('02:00')
            ->name('cleanup-old-exports')
            ->description('Clean up export files older than 7 days');

            // Update customer statistics daily
            $schedule->call(function () {
                \App\Models\Tenant\Customer::chunk(100, function ($customers) {
                    foreach ($customers as $customer) {
                        $customer->updateDaysSinceLastVisit();
                    }
                });
            })
            ->daily()
            ->at('01:00')
            ->name('update-customer-stats')
            ->description('Update customer statistics');
        });

        // Register view composers for reports
        $this->registerViewComposers();

        // Register custom validation rules if needed
        $this->registerValidationRules();
    }

    /**
     * Register view composers for report views
     */
    protected function registerViewComposers(): void
    {
        view()->composer('admin.reports.*', function ($view) {
            $view->with([
                'availableFormats' => [
                    'pdf' => 'PDF Document',
                    'excel' => 'Excel Spreadsheet',
                    'csv' => 'CSV File',
                    'json' => 'JSON Data',
                ],
                'dateRangePresets' => [
                    'today' => 'Today',
                    'yesterday' => 'Yesterday',
                    'this_week' => 'This Week',
                    'last_week' => 'Last Week',
                    'this_month' => 'This Month',
                    'last_month' => 'Last Month',
                    'last_30_days' => 'Last 30 Days',
                    'this_quarter' => 'This Quarter',
                    'last_quarter' => 'Last Quarter',
                    'this_year' => 'This Year',
                    'last_year' => 'Last Year',
                ],
            ]);
        });

        view()->composer('admin.reports.scheduled.*', function ($view) {
            $view->with([
                'scheduleTypes' => [
                    'daily' => 'Daily',
                    'weekly' => 'Weekly',
                    'monthly' => 'Monthly',
                    'quarterly' => 'Quarterly',
                    'yearly' => 'Yearly',
                ],
                'reportFormats' => [
                    'pdf' => 'PDF Document',
                    'excel' => 'Excel Spreadsheet',
                    'csv' => 'CSV File',
                    'json' => 'JSON Data',
                ],
                'daysOfWeek' => [
                    1 => 'Monday',
                    2 => 'Tuesday',
                    3 => 'Wednesday',
                    4 => 'Thursday',
                    5 => 'Friday',
                    6 => 'Saturday',
                    7 => 'Sunday',
                ],
            ]);
        });
    }

    /**
     * Register custom validation rules
     */
    protected function registerValidationRules(): void
    {
        \Illuminate\Support\Facades\Validator::extend('report_template', function ($attribute, $value, $parameters, $validator) {
            // Validate report template structure
            if (!is_array($value)) {
                return false;
            }

            $requiredKeys = ['name', 'fields'];
            foreach ($requiredKeys as $key) {
                if (!array_key_exists($key, $value)) {
                    return false;
                }
            }

            // Validate fields structure
            if (!is_array($value['fields'])) {
                return false;
            }

            foreach ($value['fields'] as $field) {
                if (!is_array($field) || !isset($field['name'], $field['type'])) {
                    return false;
                }
            }

            return true;
        });

        \Illuminate\Support\Facades\Validator::extend('schedule_config', function ($attribute, $value, $parameters, $validator) {
            // Validate schedule configuration based on schedule type
            if (!is_array($value)) {
                return true; // Allow null/empty for default configs
            }

            $data = $validator->getData();
            $scheduleType = $data['schedule_type'] ?? null;

            return match ($scheduleType) {
                'daily' => $this->validateDailySchedule($value),
                'weekly' => $this->validateWeeklySchedule($value),
                'monthly' => $this->validateMonthlySchedule($value),
                'quarterly', 'yearly' => $this->validatePeriodicSchedule($value),
                default => true,
            };
        });

        \Illuminate\Support\Facades\Validator::extend('recipients_array', function ($attribute, $value, $parameters, $validator) {
            // Validate recipients array structure
            if (!is_array($value) || empty($value)) {
                return false;
            }

            foreach ($value as $recipient) {
                if (!is_array($recipient) || !isset($recipient['email'], $recipient['name'])) {
                    return false;
                }

                if (!filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Validate daily schedule configuration
     */
    protected function validateDailySchedule(array $config): bool
    {
        $hour = $config['hour'] ?? 6;
        $minute = $config['minute'] ?? 0;

        return is_int($hour) && $hour >= 0 && $hour <= 23 &&
               is_int($minute) && $minute >= 0 && $minute <= 59;
    }

    /**
     * Validate weekly schedule configuration
     */
    protected function validateWeeklySchedule(array $config): bool
    {
        $dayOfWeek = $config['day_of_week'] ?? 1;
        $hour = $config['hour'] ?? 6;
        $minute = $config['minute'] ?? 0;

        return is_int($dayOfWeek) && $dayOfWeek >= 1 && $dayOfWeek <= 7 &&
               is_int($hour) && $hour >= 0 && $hour <= 23 &&
               is_int($minute) && $minute >= 0 && $minute <= 59;
    }

    /**
     * Validate monthly schedule configuration
     */
    protected function validateMonthlySchedule(array $config): bool
    {
        $dayOfMonth = $config['day_of_month'] ?? 1;
        $hour = $config['hour'] ?? 6;
        $minute = $config['minute'] ?? 0;

        return is_int($dayOfMonth) && $dayOfMonth >= 1 && $dayOfMonth <= 31 &&
               is_int($hour) && $hour >= 0 && $hour <= 23 &&
               is_int($minute) && $minute >= 0 && $minute <= 59;
    }

    /**
     * Validate periodic schedule configuration
     */
    protected function validatePeriodicSchedule(array $config): bool
    {
        $hour = $config['hour'] ?? 6;
        $minute = $config['minute'] ?? 0;

        return is_int($hour) && $hour >= 0 && $hour <= 23 &&
               is_int($minute) && $minute >= 0 && $minute <= 59;
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            ReportingService::class,
            DataExportService::class,
            AnalyticsService::class,
            VisualizationService::class,
            ScheduledReportService::class,
        ];
    }
}