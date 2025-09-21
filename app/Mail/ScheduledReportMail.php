<?php

namespace App\Mail;

use App\Models\Tenant\ScheduledReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public ScheduledReport $scheduledReport;
    public string $filePath;
    public array $reportData;
    public array $dateRange;
    public string $customSubject;

    /**
     * Create a new message instance.
     */
    public function __construct(
        ScheduledReport $scheduledReport,
        string $filePath,
        array $reportData,
        array $dateRange,
        string $customSubject = null
    ) {
        $this->scheduledReport = $scheduledReport;
        $this->filePath = $filePath;
        $this->reportData = $reportData;
        $this->dateRange = $dateRange;
        $this->customSubject = $customSubject ?? "Scheduled Report: {$scheduledReport->name}";
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->customSubject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.scheduled-report',
            with: [
                'reportName' => $this->scheduledReport->name,
                'reportType' => $this->scheduledReport->report_type_name,
                'reportDescription' => $this->scheduledReport->description,
                'scheduleType' => $this->scheduledReport->schedule_type,
                'dateRange' => $this->dateRange,
                'summary' => $this->generateEmailSummary(),
                'filePath' => $this->filePath,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        $attachments = [];

        if (Storage::exists($this->filePath)) {
            $attachments[] = Attachment::fromStorage($this->filePath)
                ->as($this->getAttachmentName())
                ->withMime($this->getMimeType());
        }

        return $attachments;
    }

    /**
     * Generate email summary from report data
     */
    protected function generateEmailSummary(): array
    {
        $summary = [];

        // Extract key metrics for email summary
        if (isset($this->reportData['kpis'])) {
            $summary['kpis'] = array_slice($this->reportData['kpis'], 0, 4); // Top 4 KPIs
        }

        if (isset($this->reportData['revenue_analytics'])) {
            $summary['revenue'] = [
                'total' => $this->reportData['revenue_analytics']['total_revenue'] ?? 0,
                'average_transaction' => $this->reportData['revenue_analytics']['average_transaction'] ?? 0,
                'growth' => $this->reportData['revenue_analytics']['growth_metrics']['growth_percentage'] ?? 0,
            ];
        }

        if (isset($this->reportData['booking_analytics'])) {
            $summary['bookings'] = [
                'total' => $this->reportData['booking_analytics']['total_bookings'] ?? 0,
                'completion_rate' => $this->reportData['booking_analytics']['conversion_rates']['completion_rate'] ?? 0,
                'cancellation_rate' => $this->reportData['booking_analytics']['conversion_rates']['cancellation_rate'] ?? 0,
            ];
        }

        if (isset($this->reportData['customer_analytics'])) {
            $summary['customers'] = [
                'total' => $this->reportData['customer_analytics']['total_customers'] ?? 0,
                'new' => $this->reportData['customer_analytics']['new_customers'] ?? 0,
                'retention_rate' => $this->reportData['customer_analytics']['customer_retention']['retention_rate'] ?? 0,
            ];
        }

        return $summary;
    }

    /**
     * Get attachment filename
     */
    protected function getAttachmentName(): string
    {
        $extension = pathinfo($this->filePath, PATHINFO_EXTENSION);
        $reportName = str_replace(' ', '_', strtolower($this->scheduledReport->name));
        $date = now()->format('Y-m-d');

        return "{$reportName}_{$date}.{$extension}";
    }

    /**
     * Get MIME type for attachment
     */
    protected function getMimeType(): string
    {
        $extension = pathinfo($this->filePath, PATHINFO_EXTENSION);

        return match ($extension) {
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv' => 'text/csv',
            'json' => 'application/json',
            'xml' => 'application/xml',
            default => 'application/octet-stream',
        };
    }
}

/**
 * Mail class for report generation failures
 */
class ReportFailureMail extends Mailable
{
    use Queueable, SerializesModels;

    public array $reportConfig;
    public string $errorMessage;

    public function __construct(array $reportConfig, string $errorMessage)
    {
        $this->reportConfig = $reportConfig;
        $this->errorMessage = $errorMessage;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Report Generation Failed: ' . ($this->reportConfig['title'] ?? 'Unknown Report'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.report-failure',
            with: [
                'reportType' => $this->reportConfig['type'] ?? 'Unknown',
                'reportTitle' => $this->reportConfig['title'] ?? 'Unknown Report',
                'errorMessage' => $this->errorMessage,
                'timestamp' => now()->toISOString(),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}

/**
 * Mail class for GDPR data export requests
 */
class GdprDataExportMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $customerName;
    public string $filePath;
    public array $exportMetadata;

    public function __construct(string $customerName, string $filePath, array $exportMetadata)
    {
        $this->customerName = $customerName;
        $this->filePath = $filePath;
        $this->exportMetadata = $exportMetadata;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Personal Data Export',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.gdpr-data-export',
            with: [
                'customerName' => $this->customerName,
                'exportDate' => $this->exportMetadata['export_date'] ?? now(),
                'dataTypes' => [
                    'Personal Information',
                    'Booking History',
                    'Preferences',
                    'Communication History',
                ],
                'retentionPeriod' => $this->exportMetadata['data_retention_period'] ?? 2555,
            ],
        );
    }

    public function attachments(): array
    {
        $attachments = [];

        if (Storage::exists($this->filePath)) {
            $attachments[] = Attachment::fromStorage($this->filePath)
                ->as('personal_data_export.json')
                ->withMime('application/json');
        }

        return $attachments;
    }
}