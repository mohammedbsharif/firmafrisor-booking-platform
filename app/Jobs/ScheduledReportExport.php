<?php

namespace App\Jobs;

use App\Services\DataExportService;
use App\Services\ReportingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class ScheduledReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public array $reportConfig;
    public string $schedule;

    public int $tries = 3;
    public int $timeout = 600; // 10 minutes

    /**
     * Create a new job instance.
     */
    public function __construct(array $reportConfig, string $schedule)
    {
        $this->reportConfig = $reportConfig;
        $this->schedule = $schedule;
    }

    /**
     * Execute the job.
     */
    public function handle(ReportingService $reportingService, DataExportService $exportService): void
    {
        try {
            Log::info("Starting scheduled report export", [
                'report_type' => $this->reportConfig['type'],
                'schedule' => $this->schedule,
            ]);

            // Calculate date range based on schedule
            $dateRange = $this->getDateRangeForSchedule();

            // Generate report data
            $reportData = match ($this->reportConfig['type']) {
                'executive_dashboard' => $reportingService->getExecutiveDashboard(
                    $dateRange['start'],
                    $dateRange['end']
                ),
                'business_intelligence' => $reportingService->generateBusinessIntelligenceReport(
                    $dateRange['start'],
                    $dateRange['end'],
                    $this->reportConfig['sections'] ?? []
                ),
                'operational' => $reportingService->generateOperationalReport($dateRange['start']),
                default => throw new \InvalidArgumentException("Unknown report type: {$this->reportConfig['type']}"),
            };

            // Export the report
            $filePath = $exportService->export(
                $reportData,
                $this->reportConfig['format'] ?? 'pdf',
                [
                    'title' => $this->reportConfig['title'] ?? 'Scheduled Report',
                    'filename' => $this->generateFilename(),
                    'template' => $this->reportConfig['template'] ?? 'reports.default',
                ]
            );

            // Send notifications if configured
            if (isset($this->reportConfig['notifications'])) {
                $this->sendNotifications($filePath, $reportData);
            }

            Log::info("Completed scheduled report export", [
                'file_path' => $filePath,
            ]);

        } catch (\Exception $e) {
            Log::error("Failed to export scheduled report", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Get date range based on schedule type
     */
    protected function getDateRangeForSchedule(): array
    {
        $now = Carbon::now();

        return match ($this->schedule) {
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
            default => [
                'start' => $now->copy()->subDay()->startOfDay(),
                'end' => $now->copy()->subDay()->endOfDay(),
            ],
        };
    }

    /**
     * Generate filename for the export
     */
    protected function generateFilename(): string
    {
        $timestamp = now()->format('Y-m-d_H-i-s');
        $type = str_replace(' ', '_', strtolower($this->reportConfig['type']));
        $format = $this->reportConfig['format'] ?? 'pdf';

        return "{$type}_{$this->schedule}_{$timestamp}.{$format}";
    }

    /**
     * Send notifications for the generated report
     */
    protected function sendNotifications(string $filePath, array $reportData): void
    {
        $notifications = $this->reportConfig['notifications'];

        foreach ($notifications as $notification) {
            try {
                if ($notification['type'] === 'email') {
                    $this->sendEmailNotification($notification, $filePath, $reportData);
                } elseif ($notification['type'] === 'webhook') {
                    $this->sendWebhookNotification($notification, $filePath, $reportData);
                }
            } catch (\Exception $e) {
                Log::error("Failed to send notification", [
                    'type' => $notification['type'],
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Send email notification
     */
    protected function sendEmailNotification(array $config, string $filePath, array $reportData): void
    {
        $recipients = $config['recipients'] ?? [];

        foreach ($recipients as $recipient) {
            Mail::to($recipient)
                ->send(new \App\Mail\ScheduledReportMail(
                    $this->reportConfig,
                    $filePath,
                    $reportData,
                    $this->getDateRangeForSchedule()
                ));
        }
    }

    /**
     * Send webhook notification
     */
    protected function sendWebhookNotification(array $config, string $filePath, array $reportData): void
    {
        $url = $config['url'] ?? null;

        if (!$url) {
            return;
        }

        $payload = [
            'report_type' => $this->reportConfig['type'],
            'schedule' => $this->schedule,
            'file_path' => $filePath,
            'generated_at' => now()->toISOString(),
            'summary' => $this->generateReportSummary($reportData),
        ];

        // Send HTTP request to webhook URL
        $client = new \GuzzleHttp\Client();
        $client->post($url, [
            'json' => $payload,
            'headers' => $config['headers'] ?? [],
            'timeout' => 30,
        ]);
    }

    /**
     * Generate a summary of the report data
     */
    protected function generateReportSummary(array $reportData): array
    {
        $summary = [];

        if (isset($reportData['kpis'])) {
            $summary['kpis'] = array_map(function ($kpi) {
                return [
                    'value' => $kpi['value'],
                    'growth' => $kpi['growth'] ?? 0,
                ];
            }, $reportData['kpis']);
        }

        if (isset($reportData['revenue_analytics']['total_revenue'])) {
            $summary['total_revenue'] = $reportData['revenue_analytics']['total_revenue'];
        }

        if (isset($reportData['booking_analytics']['total_bookings'])) {
            $summary['total_bookings'] = $reportData['booking_analytics']['total_bookings'];
        }

        return $summary;
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Scheduled report export job failed permanently", [
            'report_type' => $this->reportConfig['type'],
            'schedule' => $this->schedule,
            'error' => $exception->getMessage(),
        ]);

        // Optionally send failure notification
        if (isset($this->reportConfig['failure_notifications'])) {
            foreach ($this->reportConfig['failure_notifications'] as $notification) {
                try {
                    if ($notification['type'] === 'email') {
                        Mail::to($notification['recipients'])
                            ->send(new \App\Mail\ReportFailureMail(
                                $this->reportConfig,
                                $exception->getMessage()
                            ));
                    }
                } catch (\Exception $e) {
                    Log::error("Failed to send failure notification", [
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }
}