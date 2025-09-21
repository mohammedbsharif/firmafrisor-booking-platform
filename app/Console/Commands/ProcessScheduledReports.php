<?php

namespace App\Console\Commands;

use App\Services\ScheduledReportService;
use Illuminate\Console\Command;

class ProcessScheduledReports extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'reports:process-scheduled
                            {--force : Force processing of all active reports regardless of schedule}
                            {--report= : Process specific report by ID}
                            {--dry-run : Show what would be processed without actually processing}';

    /**
     * The console command description.
     */
    protected $description = 'Process scheduled reports that are due to run';

    /**
     * Execute the console command.
     */
    public function handle(ScheduledReportService $scheduledReportService): int
    {
        $this->info('Processing scheduled reports...');

        try {
            if ($this->option('report')) {
                return $this->processSingleReport($scheduledReportService, $this->option('report'));
            }

            if ($this->option('dry-run')) {
                return $this->dryRun($scheduledReportService);
            }

            $processedCount = $scheduledReportService->processDueReports();

            if ($processedCount > 0) {
                $this->info("Successfully processed {$processedCount} scheduled reports.");
            } else {
                $this->info('No scheduled reports were due for processing.');
            }

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Failed to process scheduled reports: {$e->getMessage()}");
            return self::FAILURE;
        }
    }

    /**
     * Process a single report by ID
     */
    protected function processSingleReport(ScheduledReportService $service, string $reportId): int
    {
        try {
            $report = \App\Models\Tenant\ScheduledReport::findOrFail($reportId);

            $this->info("Processing report: {$report->name}");

            $result = $service->generateScheduledReport($report);

            $this->info("Successfully generated report: {$result['file_path']}");

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Failed to process report {$reportId}: {$e->getMessage()}");
            return self::FAILURE;
        }
    }

    /**
     * Show what would be processed without actually processing
     */
    protected function dryRun(ScheduledReportService $service): int
    {
        $dueReports = \App\Models\Tenant\ScheduledReport::due()->get();

        if ($dueReports->isEmpty()) {
            $this->info('No scheduled reports are currently due for processing.');
            return self::SUCCESS;
        }

        $this->info("Found {$dueReports->count()} reports due for processing:");

        $headers = ['ID', 'Name', 'Type', 'Last Run', 'Next Run', 'Recipients'];
        $rows = [];

        foreach ($dueReports as $report) {
            $rows[] = [
                $report->id,
                $report->name,
                $report->report_type_name,
                $report->last_run_human,
                $report->next_run_human,
                count($report->recipients),
            ];
        }

        $this->table($headers, $rows);

        return self::SUCCESS;
    }
}

/**
 * Command to clean up old export files
 */
class CleanupOldExports extends Command
{
    protected $signature = 'reports:cleanup-exports
                            {--days=7 : Number of days old before files are deleted}
                            {--dry-run : Show what would be deleted without actually deleting}';

    protected $description = 'Clean up old export files';

    public function handle(\App\Services\DataExportService $exportService): int
    {
        $days = (int) $this->option('days');

        if ($this->option('dry-run')) {
            $this->info("Would clean up export files older than {$days} days.");

            $stats = $exportService->getExportStatistics();
            $this->table(
                ['Format', 'File Count', 'Total Size'],
                collect($stats)->map(function ($stat, $format) {
                    return [$format, $stat['file_count'], $stat['total_size_formatted']];
                })->toArray()
            );

            return self::SUCCESS;
        }

        try {
            $this->info("Cleaning up export files older than {$days} days...");

            $exportService->cleanupOldExports($days);

            $this->info('Export files cleanup completed successfully.');

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Failed to cleanup export files: {$e->getMessage()}");
            return self::FAILURE;
        }
    }
}

/**
 * Command to generate a report manually
 */
class GenerateReport extends Command
{
    protected $signature = 'reports:generate
                            {type : Report type (executive_dashboard, business_intelligence, operational)}
                            {--start-date= : Start date (Y-m-d format)}
                            {--end-date= : End date (Y-m-d format)}
                            {--format=pdf : Export format (pdf, excel, csv, json)}
                            {--output= : Output file path}';

    protected $description = 'Generate a report manually';

    public function handle(\App\Services\ReportingService $reportingService, \App\Services\DataExportService $exportService): int
    {
        $type = $this->argument('type');
        $format = $this->option('format');

        // Parse dates
        $startDate = $this->option('start-date')
            ? \Carbon\Carbon::parse($this->option('start-date'))
            : now()->startOfMonth();

        $endDate = $this->option('end-date')
            ? \Carbon\Carbon::parse($this->option('end-date'))
            : now()->endOfMonth();

        $this->info("Generating {$type} report for {$startDate->format('Y-m-d')} to {$endDate->format('Y-m-d')}...");

        try {
            // Generate report data
            $reportData = match ($type) {
                'executive_dashboard' => $reportingService->getExecutiveDashboard($startDate, $endDate),
                'business_intelligence' => $reportingService->generateBusinessIntelligenceReport($startDate, $endDate),
                'operational' => $reportingService->generateOperationalReport($startDate),
                default => throw new \InvalidArgumentException("Unknown report type: {$type}"),
            };

            // Export the report
            $options = [
                'title' => ucwords(str_replace('_', ' ', $type)) . ' Report',
                'filename' => $this->option('output') ?? "{$type}_" . now()->format('Y-m-d_H-i-s'),
            ];

            $filePath = $exportService->export($reportData, $format, $options);

            $this->info("Report generated successfully: {$filePath}");

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Failed to generate report: {$e->getMessage()}");
            return self::FAILURE;
        }
    }
}