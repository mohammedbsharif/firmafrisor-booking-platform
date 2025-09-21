<?php

namespace App\Services;

use App\Models\Tenant\ScheduledReport;
use App\Jobs\GenerateScheduledReport;
use App\Mail\ScheduledReportMail;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Log;

class ScheduledReportService
{
    protected ReportingService $reportingService;
    protected DataExportService $exportService;

    public function __construct(
        ReportingService $reportingService,
        DataExportService $exportService
    ) {
        $this->reportingService = $reportingService;
        $this->exportService = $exportService;
    }

    /**
     * Create a new scheduled report
     */
    public function createScheduledReport(array $config): ScheduledReport
    {
        $report = ScheduledReport::create([
            'name' => $config['name'],
            'description' => $config['description'] ?? '',
            'report_type' => $config['report_type'],
            'schedule_type' => $config['schedule_type'], // daily, weekly, monthly
            'schedule_config' => $config['schedule_config'] ?? [],
            'format' => $config['format'] ?? 'pdf',
            'recipients' => $config['recipients'] ?? [],
            'filters' => $config['filters'] ?? [],
            'is_active' => $config['is_active'] ?? true,
            'created_by' => auth()->id(),
            'next_run_at' => $this->calculateNextRun($config['schedule_type'], $config['schedule_config'] ?? []),
        ]);

        // Schedule the first run
        $this->scheduleReportGeneration($report);

        return $report;
    }

    /**
     * Update an existing scheduled report
     */
    public function updateScheduledReport(ScheduledReport $report, array $config): ScheduledReport
    {
        $report->update([
            'name' => $config['name'] ?? $report->name,
            'description' => $config['description'] ?? $report->description,
            'report_type' => $config['report_type'] ?? $report->report_type,
            'schedule_type' => $config['schedule_type'] ?? $report->schedule_type,
            'schedule_config' => $config['schedule_config'] ?? $report->schedule_config,
            'format' => $config['format'] ?? $report->format,
            'recipients' => $config['recipients'] ?? $report->recipients,
            'filters' => $config['filters'] ?? $report->filters,
            'is_active' => $config['is_active'] ?? $report->is_active,
            'next_run_at' => $this->calculateNextRun(
                $config['schedule_type'] ?? $report->schedule_type,
                $config['schedule_config'] ?? $report->schedule_config
            ),
        ]);

        // Reschedule if needed
        if ($report->is_active) {
            $this->scheduleReportGeneration($report);
        }

        return $report;
    }

    /**
     * Generate a scheduled report
     */
    public function generateScheduledReport(ScheduledReport $scheduledReport): array
    {
        try {
            Log::info("Generating scheduled report: {$scheduledReport->name}");

            // Calculate date range based on schedule type
            $dateRange = $this->getDateRangeForReport($scheduledReport);

            // Generate the report data
            $reportData = $this->generateReportData(
                $scheduledReport->report_type,
                $dateRange['start'],
                $dateRange['end'],
                $scheduledReport->filters
            );

            // Export the report
            $filePath = $this->exportService->export(
                $reportData,
                $scheduledReport->format,
                [
                    'title' => $scheduledReport->name,
                    'filename' => $this->generateReportFilename($scheduledReport),
                    'template' => $this->getReportTemplate($scheduledReport->report_type),
                ]
            );

            // Send to recipients
            $this->sendReportToRecipients($scheduledReport, $filePath, $reportData);

            // Update last run and calculate next run
            $scheduledReport->update([
                'last_run_at' => now(),
                'next_run_at' => $this->calculateNextRun(
                    $scheduledReport->schedule_type,
                    $scheduledReport->schedule_config
                ),
                'run_count' => $scheduledReport->run_count + 1,
                'last_status' => 'success',
                'last_error' => null,
            ]);

            Log::info("Successfully generated scheduled report: {$scheduledReport->name}");

            return [
                'success' => true,
                'file_path' => $filePath,
                'report_data' => $reportData,
            ];

        } catch (\Exception $e) {
            Log::error("Failed to generate scheduled report: {$scheduledReport->name}", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $scheduledReport->update([
                'last_run_at' => now(),
                'last_status' => 'failed',
                'last_error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Schedule the next report generation
     */
    public function scheduleReportGeneration(ScheduledReport $report): void
    {
        if (!$report->is_active || !$report->next_run_at) {
            return;
        }

        GenerateScheduledReport::dispatch($report)
            ->delay($report->next_run_at);
    }

    /**
     * Process all due reports
     */
    public function processDueReports(): int
    {
        $dueReports = ScheduledReport::where('is_active', true)
            ->where('next_run_at', '<=', now())
            ->get();

        $processedCount = 0;

        foreach ($dueReports as $report) {
            try {
                $this->generateScheduledReport($report);
                $processedCount++;
            } catch (\Exception $e) {
                Log::error("Failed to process scheduled report: {$report->name}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $processedCount;
    }

    /**
     * Get all scheduled reports with their status
     */
    public function getScheduledReportsWithStatus(): array
    {
        return ScheduledReport::orderBy('created_at', 'desc')
            ->get()
            ->map(function ($report) {
                return [
                    'id' => $report->id,
                    'name' => $report->name,
                    'report_type' => $report->report_type,
                    'schedule_type' => $report->schedule_type,
                    'format' => $report->format,
                    'is_active' => $report->is_active,
                    'last_run_at' => $report->last_run_at?->toISOString(),
                    'next_run_at' => $report->next_run_at?->toISOString(),
                    'last_status' => $report->last_status,
                    'run_count' => $report->run_count,
                    'recipient_count' => count($report->recipients),
                ];
            })
            ->toArray();
    }

    /**
     * Preview a scheduled report
     */
    public function previewScheduledReport(ScheduledReport $report): array
    {
        $dateRange = $this->getDateRangeForReport($report);

        return $this->generateReportData(
            $report->report_type,
            $dateRange['start'],
            $dateRange['end'],
            $report->filters
        );
    }

    /**
     * Generate standard report templates
     */
    public function getReportTemplates(): array
    {
        return [
            'executive_dashboard' => [
                'name' => 'Executive Dashboard',
                'description' => 'High-level KPIs and business metrics',
                'sections' => ['kpis', 'revenue_analytics', 'booking_analytics'],
                'default_schedule' => 'weekly',
                'formats' => ['pdf', 'excel'],
            ],
            'daily_operations' => [
                'name' => 'Daily Operations Report',
                'description' => 'Daily booking summary and operations overview',
                'sections' => ['daily_schedule', 'booking_summary', 'staff_workload'],
                'default_schedule' => 'daily',
                'formats' => ['pdf', 'excel'],
            ],
            'weekly_performance' => [
                'name' => 'Weekly Performance Report',
                'description' => 'Weekly business performance analysis',
                'sections' => ['revenue_analytics', 'booking_performance', 'staff_performance'],
                'default_schedule' => 'weekly',
                'formats' => ['pdf', 'excel'],
            ],
            'monthly_analytics' => [
                'name' => 'Monthly Analytics Report',
                'description' => 'Comprehensive monthly business intelligence',
                'sections' => ['revenue_analytics', 'customer_analytics', 'service_performance'],
                'default_schedule' => 'monthly',
                'formats' => ['pdf', 'excel'],
            ],
            'customer_insights' => [
                'name' => 'Customer Insights Report',
                'description' => 'Customer behavior and retention analysis',
                'sections' => ['customer_analytics', 'loyalty_metrics', 'churn_analysis'],
                'default_schedule' => 'monthly',
                'formats' => ['pdf', 'excel'],
            ],
            'financial_summary' => [
                'name' => 'Financial Summary',
                'description' => 'Revenue and financial performance overview',
                'sections' => ['revenue_analytics', 'payment_analysis', 'growth_metrics'],
                'default_schedule' => 'monthly',
                'formats' => ['pdf', 'excel'],
            ],
        ];
    }

    /**
     * Calculate the next run time based on schedule configuration
     */
    protected function calculateNextRun(string $scheduleType, array $config = []): Carbon
    {
        $now = now();

        return match ($scheduleType) {
            'daily' => $now->addDay()->setTime(
                $config['hour'] ?? 6,
                $config['minute'] ?? 0
            ),
            'weekly' => $now->next($config['day_of_week'] ?? 1)->setTime(
                $config['hour'] ?? 6,
                $config['minute'] ?? 0
            ),
            'monthly' => $now->addMonth()->setDay($config['day_of_month'] ?? 1)->setTime(
                $config['hour'] ?? 6,
                $config['minute'] ?? 0
            ),
            'quarterly' => $now->addQuarter()->firstOfQuarter()->setTime(
                $config['hour'] ?? 6,
                $config['minute'] ?? 0
            ),
            'yearly' => $now->addYear()->firstOfYear()->setTime(
                $config['hour'] ?? 6,
                $config['minute'] ?? 0
            ),
            default => $now->addDay(),
        };
    }

    /**
     * Get date range for report based on schedule type
     */
    protected function getDateRangeForReport(ScheduledReport $report): array
    {
        $now = now();

        return match ($report->schedule_type) {
            'daily' => [
                'start' => $now->copy()->subDay()->startOfDay(),
                'end' => $now->copy()->subDay()->endOfDay(),
            ],
            'weekly' => [
                'start' => $now->copy()->subWeek()->startOfWeek(),
                'end' => $now->copy()->subWeek()->endOfWeek(),
            ],
            'monthly' => [
                'start' => $now->copy()->subMonth()->startOfMonth(),
                'end' => $now->copy()->subMonth()->endOfMonth(),
            ],
            'quarterly' => [
                'start' => $now->copy()->subQuarter()->firstOfQuarter(),
                'end' => $now->copy()->subQuarter()->lastOfQuarter(),
            ],
            'yearly' => [
                'start' => $now->copy()->subYear()->startOfYear(),
                'end' => $now->copy()->subYear()->endOfYear(),
            ],
            default => [
                'start' => $now->copy()->subDay()->startOfDay(),
                'end' => $now->copy()->subDay()->endOfDay(),
            ],
        };
    }

    /**
     * Generate report data based on type
     */
    protected function generateReportData(
        string $reportType,
        Carbon $startDate,
        Carbon $endDate,
        array $filters = []
    ): array {
        return match ($reportType) {
            'executive_dashboard' => $this->reportingService->getExecutiveDashboard($startDate, $endDate),
            'daily_operations' => $this->reportingService->generateOperationalReport($startDate),
            'weekly_performance', 'monthly_analytics' => $this->reportingService->generateBusinessIntelligenceReport(
                $startDate,
                $endDate,
                $filters['sections'] ?? []
            ),
            'customer_insights' => [
                'customer_analytics' => $this->reportingService->getCustomerAnalytics($startDate, $endDate),
                'loyalty_metrics' => [], // Would be implemented
                'churn_analysis' => [], // Would be implemented
            ],
            'financial_summary' => [
                'revenue_analytics' => $this->reportingService->getRevenueAnalytics($startDate, $endDate),
                'payment_analysis' => [], // Would be implemented
                'growth_metrics' => [], // Would be implemented
            ],
            default => $this->reportingService->generateBusinessIntelligenceReport($startDate, $endDate),
        };
    }

    /**
     * Generate filename for report
     */
    protected function generateReportFilename(ScheduledReport $report): string
    {
        $timestamp = now()->format('Y-m-d_H-i-s');
        $name = str_replace(' ', '_', strtolower($report->name));

        return "{$name}_{$timestamp}.{$report->format}";
    }

    /**
     * Get template for report type
     */
    protected function getReportTemplate(string $reportType): string
    {
        $templates = [
            'executive_dashboard' => 'reports.executive_dashboard',
            'daily_operations' => 'reports.daily_operations',
            'weekly_performance' => 'reports.weekly_performance',
            'monthly_analytics' => 'reports.monthly_analytics',
            'customer_insights' => 'reports.customer_insights',
            'financial_summary' => 'reports.financial_summary',
        ];

        return $templates[$reportType] ?? 'reports.default';
    }

    /**
     * Send report to recipients
     */
    protected function sendReportToRecipients(
        ScheduledReport $scheduledReport,
        string $filePath,
        array $reportData
    ): void {
        $recipients = $scheduledReport->recipients;

        if (empty($recipients)) {
            return;
        }

        $subject = "Scheduled Report: {$scheduledReport->name}";
        $dateRange = $this->getDateRangeForReport($scheduledReport);

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient['email'])
                    ->send(new ScheduledReportMail(
                        $scheduledReport,
                        $filePath,
                        $reportData,
                        $dateRange,
                        $subject
                    ));

                Log::info("Sent scheduled report to: {$recipient['email']}");
            } catch (\Exception $e) {
                Log::error("Failed to send scheduled report to: {$recipient['email']}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Delete a scheduled report
     */
    public function deleteScheduledReport(ScheduledReport $report): bool
    {
        return $report->delete();
    }

    /**
     * Activate/deactivate a scheduled report
     */
    public function toggleScheduledReport(ScheduledReport $report): ScheduledReport
    {
        $report->update([
            'is_active' => !$report->is_active,
            'next_run_at' => !$report->is_active ? null : $this->calculateNextRun(
                $report->schedule_type,
                $report->schedule_config
            ),
        ]);

        if ($report->is_active) {
            $this->scheduleReportGeneration($report);
        }

        return $report;
    }

    /**
     * Get report generation history
     */
    public function getReportHistory(ScheduledReport $report, int $limit = 50): array
    {
        // This would require a separate report_executions table
        // For now, return basic information
        return [
            'total_runs' => $report->run_count,
            'last_run' => $report->last_run_at?->toISOString(),
            'last_status' => $report->last_status,
            'success_rate' => $this->calculateSuccessRate($report),
        ];
    }

    /**
     * Calculate success rate for a scheduled report
     */
    protected function calculateSuccessRate(ScheduledReport $report): float
    {
        // This would require tracking individual run results
        // For now, return a simplified calculation
        return $report->last_status === 'success' ? 100.0 : 0.0;
    }

    /**
     * Validate report configuration
     */
    public function validateReportConfig(array $config): array
    {
        $errors = [];

        if (empty($config['name'])) {
            $errors[] = 'Report name is required';
        }

        if (empty($config['report_type'])) {
            $errors[] = 'Report type is required';
        }

        if (empty($config['schedule_type'])) {
            $errors[] = 'Schedule type is required';
        }

        if (!in_array($config['schedule_type'] ?? '', ['daily', 'weekly', 'monthly', 'quarterly', 'yearly'])) {
            $errors[] = 'Invalid schedule type';
        }

        if (!in_array($config['format'] ?? '', ['pdf', 'excel', 'csv', 'json'])) {
            $errors[] = 'Invalid export format';
        }

        if (empty($config['recipients'])) {
            $errors[] = 'At least one recipient is required';
        }

        return $errors;
    }
}