<?php

namespace App\Jobs;

use App\Models\Tenant\EmailLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class SendBookingEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $mailable;
    protected $recipientEmail;
    protected $emailType;
    protected $bookingId;
    protected $tenantId;

    /**
     * The number of times the job may be attempted.
     */
    public $tries = 3;

    /**
     * The maximum number of seconds the job can run.
     */
    public $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(Mailable $mailable, string $recipientEmail, string $emailType, int $bookingId)
    {
        $this->mailable = $mailable;
        $this->recipientEmail = $recipientEmail;
        $this->emailType = $emailType;
        $this->bookingId = $bookingId;
        $this->tenantId = tenant('id');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // Set tenant context for multi-tenancy
            if ($this->tenantId) {
                tenancy()->initializeTenancy($this->tenantId);
            }

            // Send the email
            Mail::to($this->recipientEmail)->send($this->mailable);

            // Log successful email send
            $this->logEmailSent();

            Log::info('Booking email sent successfully', [
                'email_type' => $this->emailType,
                'booking_id' => $this->bookingId,
                'recipient' => $this->recipientEmail,
                'tenant_id' => $this->tenantId,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to send booking email', [
                'email_type' => $this->emailType,
                'booking_id' => $this->bookingId,
                'recipient' => $this->recipientEmail,
                'tenant_id' => $this->tenantId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Log failed email attempt
            $this->logEmailFailed($e->getMessage());

            throw $e; // Re-throw to trigger retry
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Booking email job failed permanently', [
            'email_type' => $this->emailType,
            'booking_id' => $this->bookingId,
            'recipient' => $this->recipientEmail,
            'tenant_id' => $this->tenantId,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
        ]);

        // Update email log with failed status
        try {
            if ($this->tenantId) {
                tenancy()->initializeTenancy($this->tenantId);
            }

            $this->logEmailFailed($exception->getMessage(), true);
        } catch (\Exception $e) {
            Log::error('Failed to log email failure', [
                'email_type' => $this->emailType,
                'booking_id' => $this->bookingId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Log successful email send
     */
    protected function logEmailSent(): void
    {
        try {
            EmailLog::create([
                'booking_id' => $this->bookingId,
                'email_type' => $this->emailType,
                'recipient_email' => $this->recipientEmail,
                'subject' => $this->getEmailSubject(),
                'sent_at' => now(),
                'status' => EmailLog::STATUS_SENT,
                'tenant_id' => $this->tenantId,
                'metadata' => [
                    'job_attempts' => $this->attempts(),
                    'job_uuid' => $this->job?->uuid(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to log email sent', [
                'booking_id' => $this->bookingId,
                'email_type' => $this->emailType,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Log failed email send
     */
    protected function logEmailFailed(string $errorMessage, bool $permanentFailure = false): void
    {
        try {
            EmailLog::create([
                'booking_id' => $this->bookingId,
                'email_type' => $this->emailType,
                'recipient_email' => $this->recipientEmail,
                'subject' => $this->getEmailSubject(),
                'sent_at' => now(),
                'status' => EmailLog::STATUS_FAILED,
                'tenant_id' => $this->tenantId,
                'metadata' => [
                    'error_message' => $errorMessage,
                    'job_attempts' => $this->attempts(),
                    'job_uuid' => $this->job?->uuid(),
                    'permanent_failure' => $permanentFailure,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to log email failure', [
                'booking_id' => $this->bookingId,
                'email_type' => $this->emailType,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Get email subject from mailable
     */
    protected function getEmailSubject(): ?string
    {
        try {
            if (method_exists($this->mailable, 'envelope')) {
                $envelope = $this->mailable->envelope();
                return $envelope->subject ?? null;
            }
        } catch (\Exception $e) {
            Log::warning('Could not extract email subject', [
                'email_type' => $this->emailType,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        return [30, 300, 900]; // 30 seconds, 5 minutes, 15 minutes
    }

    /**
     * Determine if the job should be retried based on the exception.
     */
    public function shouldRetry(\Throwable $exception): bool
    {
        // Don't retry on authentication errors or invalid email addresses
        if (strpos($exception->getMessage(), 'Invalid address') !== false) {
            return false;
        }

        if (strpos($exception->getMessage(), 'Authentication failed') !== false) {
            return false;
        }

        // Retry on temporary failures
        return true;
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'email',
            'booking',
            $this->emailType,
            "booking:{$this->bookingId}",
            "tenant:{$this->tenantId}",
        ];
    }
}