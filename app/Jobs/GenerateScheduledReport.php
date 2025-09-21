<?php

namespace App\Jobs;

use App\Models\Tenant\ScheduledReport;
use App\Services\ScheduledReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateScheduledReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ScheduledReport $scheduledReport;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of seconds the job can run before timing out.
     */
    public int $timeout = 300; // 5 minutes

    /**
     * Create a new job instance.
     */
    public function __construct(ScheduledReport $scheduledReport)
    {
        $this->scheduledReport = $scheduledReport;
    }

    /**
     * Execute the job.
     */
    public function handle(ScheduledReportService $reportService): void
    {
        try {
            Log::info("Starting scheduled report generation", [
                'report_id' => $this->scheduledReport->id,
                'report_name' => $this->scheduledReport->name,
            ]);

            // Set status to running
            $this->scheduledReport->update(['last_status' => 'running']);

            // Generate the report
            $result = $reportService->generateScheduledReport($this->scheduledReport);

            // Schedule the next run
            $reportService->scheduleReportGeneration($this->scheduledReport);

            Log::info("Completed scheduled report generation", [
                'report_id' => $this->scheduledReport->id,
                'file_path' => $result['file_path'],
            ]);

        } catch (\Exception $e) {
            Log::error("Failed to generate scheduled report", [
                'report_id' => $this->scheduledReport->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Update status to failed
            $this->scheduledReport->update([
                'last_status' => 'failed',
                'last_error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Scheduled report job failed permanently", [
            'report_id' => $this->scheduledReport->id,
            'error' => $exception->getMessage(),
        ]);

        $this->scheduledReport->update([
            'last_status' => 'failed',
            'last_error' => $exception->getMessage(),
        ]);
    }
}

/**
 * Job for processing multiple scheduled reports
 */
class ProcessScheduledReports implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 600; // 10 minutes

    /**
     * Execute the job.
     */
    public function handle(ScheduledReportService $reportService): void
    {
        Log::info("Processing due scheduled reports");

        $processedCount = $reportService->processDueReports();

        Log::info("Processed scheduled reports", [
            'count' => $processedCount,
        ]);
    }
}