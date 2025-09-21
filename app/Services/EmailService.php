<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use App\Models\Tenant\EmailLog;
use App\Mail\BookingConfirmationMail;
use App\Mail\BookingReminderMail;
use App\Mail\BookingRescheduledMail;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingFollowUpMail;
use App\Jobs\SendBookingEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

class EmailService
{
    protected IcsGenerator $icsGenerator;
    protected BrandingService $brandingService;

    public function __construct(IcsGenerator $icsGenerator, BrandingService $brandingService)
    {
        $this->icsGenerator = $icsGenerator;
        $this->brandingService = $brandingService;
    }

    /**
     * Send booking confirmation email with ICS invite
     */
    public function sendBookingConfirmation(Booking $booking, bool $queue = true): bool
    {
        try {
            if (!$booking->customer || !$booking->customer->email) {
                Log::warning('Cannot send booking confirmation - no customer email', [
                    'booking_id' => $booking->id,
                    'booking_number' => $booking->booking_number
                ]);
                return false;
            }

            $icsContent = $this->icsGenerator->generateBookingInvite($booking);
            $branding = $this->brandingService->getTenantBranding();

            $mail = new BookingConfirmationMail($booking, $icsContent, $branding);

            if ($queue) {
                Queue::push(new SendBookingEmail($mail, $booking->customer->email, 'booking_confirmation', $booking->id));
            } else {
                Mail::to($booking->customer->email)->send($mail);
                $this->logEmailSent($booking, 'booking_confirmation', $booking->customer->email);
            }

            // Mark confirmation as sent
            $booking->update(['confirmation_sent' => true]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send booking confirmation email', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }

    /**
     * Send booking reminder email
     */
    public function sendBookingReminder(Booking $booking, int $hoursAhead = 24, bool $queue = true): bool
    {
        try {
            if (!$booking->customer || !$booking->customer->email) {
                Log::warning('Cannot send booking reminder - no customer email', [
                    'booking_id' => $booking->id
                ]);
                return false;
            }

            // Check if reminder was already sent recently
            if ($booking->last_reminder_sent_at &&
                $booking->last_reminder_sent_at->diffInHours(now()) < 6) {
                Log::info('Skipping reminder - already sent recently', [
                    'booking_id' => $booking->id,
                    'last_sent' => $booking->last_reminder_sent_at
                ]);
                return false;
            }

            $icsContent = $this->icsGenerator->generateReminderInvite($booking);
            $branding = $this->brandingService->getTenantBranding();

            $mail = new BookingReminderMail($booking, $hoursAhead, $icsContent, $branding);

            if ($queue) {
                Queue::push(new SendBookingEmail($mail, $booking->customer->email, 'booking_reminder', $booking->id));
            } else {
                Mail::to($booking->customer->email)->send($mail);
                $this->logEmailSent($booking, 'booking_reminder', $booking->customer->email);
            }

            // Update reminder tracking
            $booking->update([
                'reminder_sent' => true,
                'last_reminder_sent_at' => now()
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send booking reminder email', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send booking rescheduled email
     */
    public function sendBookingRescheduled(Booking $booking, \Carbon\Carbon $oldStartTime, \Carbon\Carbon $oldEndTime, bool $queue = true): bool
    {
        try {
            if (!$booking->customer || !$booking->customer->email) {
                Log::warning('Cannot send booking rescheduled email - no customer email', [
                    'booking_id' => $booking->id
                ]);
                return false;
            }

            $icsContent = $this->icsGenerator->generateBookingInvite($booking);
            $branding = $this->brandingService->getTenantBranding();

            $mail = new BookingRescheduledMail($booking, $oldStartTime, $oldEndTime, $icsContent, $branding);

            if ($queue) {
                Queue::push(new SendBookingEmail($mail, $booking->customer->email, 'booking_rescheduled', $booking->id));
            } else {
                Mail::to($booking->customer->email)->send($mail);
                $this->logEmailSent($booking, 'booking_rescheduled', $booking->customer->email);
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send booking rescheduled email', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send booking cancelled email
     */
    public function sendBookingCancelled(Booking $booking, string $reason = null, bool $queue = true): bool
    {
        try {
            if (!$booking->customer || !$booking->customer->email) {
                Log::warning('Cannot send booking cancelled email - no customer email', [
                    'booking_id' => $booking->id
                ]);
                return false;
            }

            $icsContent = $this->icsGenerator->generateCancellationInvite($booking);
            $branding = $this->brandingService->getTenantBranding();

            $mail = new BookingCancelledMail($booking, $reason, $icsContent, $branding);

            if ($queue) {
                Queue::push(new SendBookingEmail($mail, $booking->customer->email, 'booking_cancelled', $booking->id));
            } else {
                Mail::to($booking->customer->email)->send($mail);
                $this->logEmailSent($booking, 'booking_cancelled', $booking->customer->email);
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send booking cancelled email', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send booking follow-up email
     */
    public function sendBookingFollowUp(Booking $booking, bool $queue = true): bool
    {
        try {
            if (!$booking->customer || !$booking->customer->email) {
                Log::warning('Cannot send booking follow-up email - no customer email', [
                    'booking_id' => $booking->id
                ]);
                return false;
            }

            // Don't send follow-up if already sent
            if ($booking->follow_up_sent) {
                Log::info('Follow-up already sent for booking', [
                    'booking_id' => $booking->id
                ]);
                return false;
            }

            // Only send follow-up for completed bookings
            if ($booking->status !== Booking::STATUS_COMPLETED) {
                Log::info('Cannot send follow-up - booking not completed', [
                    'booking_id' => $booking->id,
                    'status' => $booking->status
                ]);
                return false;
            }

            $branding = $this->brandingService->getTenantBranding();
            $mail = new BookingFollowUpMail($booking, $branding);

            if ($queue) {
                Queue::push(new SendBookingEmail($mail, $booking->customer->email, 'booking_follow_up', $booking->id));
            } else {
                Mail::to($booking->customer->email)->send($mail);
                $this->logEmailSent($booking, 'booking_follow_up', $booking->customer->email);
            }

            // Mark follow-up as sent
            $booking->update(['follow_up_sent' => true]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send booking follow-up email', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send batch reminders for upcoming bookings
     */
    public function sendBatchReminders(int $hoursAhead = 24, int $limit = 100): array
    {
        $results = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0
        ];

        $bookings = Booking::needsReminder($hoursAhead)
            ->with(['customer', 'service', 'location', 'assignedStaff'])
            ->limit($limit)
            ->get();

        foreach ($bookings as $booking) {
            if ($this->sendBookingReminder($booking, $hoursAhead)) {
                $results['sent']++;
            } else {
                $results['failed']++;
            }
        }

        Log::info('Batch reminder sending completed', [
            'hours_ahead' => $hoursAhead,
            'results' => $results
        ]);

        return $results;
    }

    /**
     * Send batch follow-ups for completed bookings
     */
    public function sendBatchFollowUps(int $hoursAfter = 24, int $limit = 50): array
    {
        $results = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0
        ];

        $fromTime = now()->subHours($hoursAfter + 2); // 2-hour window
        $toTime = now()->subHours($hoursAfter - 2);

        $bookings = Booking::where('status', Booking::STATUS_COMPLETED)
            ->where('follow_up_sent', false)
            ->whereBetween('service_completed_at', [$fromTime, $toTime])
            ->with(['customer', 'service', 'location', 'assignedStaff'])
            ->limit($limit)
            ->get();

        foreach ($bookings as $booking) {
            if ($this->sendBookingFollowUp($booking)) {
                $results['sent']++;
            } else {
                $results['failed']++;
            }
        }

        Log::info('Batch follow-up sending completed', [
            'hours_after' => $hoursAfter,
            'results' => $results
        ]);

        return $results;
    }

    /**
     * Log email sent for tracking and compliance
     */
    protected function logEmailSent(Booking $booking, string $emailType, string $recipientEmail): void
    {
        try {
            EmailLog::create([
                'booking_id' => $booking->id,
                'email_type' => $emailType,
                'recipient_email' => $recipientEmail,
                'sent_at' => now(),
                'tenant_id' => tenant('id'),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to log email sent', [
                'booking_id' => $booking->id,
                'email_type' => $emailType,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get email delivery statistics
     */
    public function getEmailStats(\Carbon\Carbon $from = null, \Carbon\Carbon $to = null): array
    {
        $from = $from ?? now()->subDays(30);
        $to = $to ?? now();

        $query = EmailLog::whereBetween('sent_at', [$from, $to]);

        return [
            'total_sent' => $query->count(),
            'by_type' => $query->groupBy('email_type')
                              ->selectRaw('email_type, count(*) as count')
                              ->pluck('count', 'email_type')
                              ->toArray(),
            'by_day' => $query->selectRaw('DATE(sent_at) as date, count(*) as count')
                             ->groupBy('date')
                             ->orderBy('date')
                             ->pluck('count', 'date')
                             ->toArray(),
        ];
    }

    /**
     * Test email configuration
     */
    public function testEmailConfiguration(): array
    {
        try {
            $testEmail = config('mail.test_email', 'test@firmafrisor.dk');

            Mail::raw('This is a test email from Firmafrisør booking system.', function ($message) use ($testEmail) {
                $message->to($testEmail)
                        ->subject('Test Email - Firmafrisør Booking System');
            });

            return [
                'success' => true,
                'message' => 'Test email sent successfully to ' . $testEmail
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to send test email: ' . $e->getMessage()
            ];
        }
    }
}