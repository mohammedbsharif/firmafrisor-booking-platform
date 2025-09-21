<?php

namespace App\Services\Notifications\Channels;

use App\Models\Tenant\NotificationQueue;
use App\Mail\BookingConfirmationMail;
use App\Mail\BookingReminderMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Mail\Mailable;

/**
 * Email notification channel
 * Handles email delivery with tenant branding and tracking
 */
class EmailChannel
{
    protected array $config;

    public function __construct()
    {
        $this->config = config('mail', []);
    }

    /**
     * Deliver email notification
     */
    public function deliver(NotificationQueue $notification, array $content): array
    {
        $recipient = $content['recipient'];
        $email = $recipient['customer_email'];

        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email address');
        }

        try {
            // Create mailable based on notification type
            $mailable = $this->createMailable($notification, $content);

            // Send the email
            Mail::to($email)->send($mailable);

            // Return delivery result
            return [
                'success' => true,
                'message_id' => $this->generateMessageId($notification),
                'recipient' => $email,
                'timestamp' => now()->toISOString(),
            ];

        } catch (\Exception $e) {
            Log::error('Email delivery failed', [
                'notification_id' => $notification->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            throw new \Exception("Email delivery failed: {$e->getMessage()}");
        }
    }

    /**
     * Create appropriate mailable for notification type
     */
    protected function createMailable(NotificationQueue $notification, array $content): Mailable
    {
        switch ($notification->notification_type) {
            case 'booking_confirmation':
                return $this->createBookingConfirmationMail($notification, $content);
            case 'appointment_reminder_24h':
            case 'appointment_reminder_2h':
                return $this->createReminderMail($notification, $content);
            case 'follow_up_survey':
                return $this->createFollowUpMail($notification, $content);
            default:
                return $this->createGenericMail($notification, $content);
        }
    }

    /**
     * Create booking confirmation email
     */
    protected function createBookingConfirmationMail(NotificationQueue $notification, array $content): Mailable
    {
        // This would integrate with the existing BookingConfirmationMail class
        $booking = $this->getBookingFromNotification($notification);

        if ($booking) {
            return new BookingConfirmationMail(
                $booking,
                $this->extractActionTokens($content),
                $this->generateICSAttachment($notification, $content),
                $this->getTenantBranding($notification->tenant_id)
            );
        }

        // Fallback to generic email
        return $this->createGenericMail($notification, $content);
    }

    /**
     * Create reminder email
     */
    protected function createReminderMail(NotificationQueue $notification, array $content): Mailable
    {
        $booking = $this->getBookingFromNotification($notification);

        if ($booking) {
            return new BookingReminderMail(
                $booking,
                $notification->notification_type,
                $this->getTenantBranding($notification->tenant_id)
            );
        }

        return $this->createGenericMail($notification, $content);
    }

    /**
     * Create follow-up email
     */
    protected function createFollowUpMail(NotificationQueue $notification, array $content): Mailable
    {
        // Would create a specific FollowUpMail class
        return $this->createGenericMail($notification, $content);
    }

    /**
     * Create generic email for any notification type
     */
    protected function createGenericMail(NotificationQueue $notification, array $content): Mailable
    {
        return new class($notification, $content) extends Mailable {
            protected $notification;
            protected $content;

            public function __construct($notification, $content)
            {
                $this->notification = $notification;
                $this->content = $content;
            }

            public function build()
            {
                $subject = $this->content['subject'] ?? 'Notification from ' . ($this->content['recipient']['business_name'] ?? 'Firmafrisør');

                $email = $this->subject($subject)
                    ->from(
                        config('mail.from.address', 'noreply@firmafrisor.dk'),
                        $this->content['recipient']['business_name'] ?? 'Firmafrisør'
                    );

                // Use HTML template if available, otherwise text
                if (!empty($this->content['body_html'])) {
                    $email->view('emails.notifications.generic-html', [
                        'content' => $this->content,
                        'notification' => $this->notification,
                    ]);
                } else {
                    $email->text('emails.notifications.generic-text', [
                        'content' => $this->content,
                        'notification' => $this->notification,
                    ]);
                }

                // Add unsubscribe header
                if (!empty($this->content['unsubscribe_url'])) {
                    $email->withSwiftMessage(function ($message) {
                        $message->getHeaders()->addTextHeader('List-Unsubscribe', '<' . $this->content['unsubscribe_url'] . '>');
                    });
                }

                return $email;
            }
        };
    }

    /**
     * Get booking from notification payload
     */
    protected function getBookingFromNotification(NotificationQueue $notification): ?\App\Models\Tenant\Booking
    {
        $bookingData = $notification->payload['booking'] ?? null;

        if ($bookingData && isset($bookingData['id'])) {
            return \App\Models\Tenant\Booking::find($bookingData['id']);
        }

        return null;
    }

    /**
     * Extract action tokens from content
     */
    protected function extractActionTokens(array $content): ?array
    {
        // This would extract tokens for booking actions
        return null;
    }

    /**
     * Generate ICS calendar attachment
     */
    protected function generateICSAttachment(NotificationQueue $notification, array $content): ?string
    {
        $bookingData = $notification->payload['booking'] ?? null;

        if (!$bookingData) {
            return null;
        }

        $startTime = date('Ymd\THis\Z', strtotime($bookingData['scheduled_at']));
        $endTime = date('Ymd\THis\Z', strtotime($bookingData['scheduled_at'] . ' +' . $bookingData['duration_minutes'] . ' minutes'));
        $now = date('Ymd\THis\Z');

        $serviceName = $notification->payload['service']['name'] ?? 'Appointment';
        $locationName = $notification->payload['location']['name'] ?? '';
        $businessName = $content['recipient']['business_name'] ?? 'Firmafrisør';

        return "BEGIN:VCALENDAR\r\n" .
               "VERSION:2.0\r\n" .
               "PRODID:-//{$businessName}//Booking System//DA\r\n" .
               "METHOD:REQUEST\r\n" .
               "BEGIN:VEVENT\r\n" .
               "UID:booking-{$notification->id}@" . parse_url(config('app.url'), PHP_URL_HOST) . "\r\n" .
               "DTSTAMP:{$now}\r\n" .
               "DTSTART:{$startTime}\r\n" .
               "DTEND:{$endTime}\r\n" .
               "SUMMARY:{$serviceName}\r\n" .
               "DESCRIPTION:Booking confirmation\r\n" .
               "LOCATION:{$locationName}\r\n" .
               "STATUS:CONFIRMED\r\n" .
               "END:VEVENT\r\n" .
               "END:VCALENDAR\r\n";
    }

    /**
     * Get tenant branding configuration
     */
    protected function getTenantBranding(int $tenantId): array
    {
        // This would fetch tenant-specific branding from database
        return [
            'business_name' => tenant('name') ?? 'Firmafrisør',
            'contact_email' => tenant('email') ?? 'kontakt@firmafrisor.dk',
            'logo_url' => null,
            'primary_color' => '#007bff',
            'secondary_color' => '#6c757d',
        ];
    }

    /**
     * Generate unique message ID
     */
    protected function generateMessageId(NotificationQueue $notification): string
    {
        return 'notification-' . $notification->id . '-' . time() . '@' . parse_url(config('app.url'), PHP_URL_HOST);
    }

    /**
     * Health check for email channel
     */
    public function healthCheck(): array
    {
        try {
            // Test SMTP connection
            $transport = Mail::getSwiftMailer()->getTransport();

            if (method_exists($transport, 'start')) {
                $transport->start();
                $status = 'healthy';
                $message = 'SMTP connection successful';
            } else {
                $status = 'healthy';
                $message = 'Mail transport ready';
            }

            return [
                'status' => $status,
                'message' => $message,
                'driver' => config('mail.default'),
                'timestamp' => now()->toISOString(),
            ];

        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => 'SMTP connection failed: ' . $e->getMessage(),
                'driver' => config('mail.default'),
                'timestamp' => now()->toISOString(),
            ];
        }
    }

    /**
     * Get email delivery statistics
     */
    public function getStats(int $tenantId, string $period = '24h'): array
    {
        // This would query delivery logs for email-specific stats
        return [
            'sent' => 0,
            'delivered' => 0,
            'opened' => 0,
            'clicked' => 0,
            'bounced' => 0,
            'complaints' => 0,
            'open_rate' => 0.0,
            'click_rate' => 0.0,
            'bounce_rate' => 0.0,
        ];
    }
}