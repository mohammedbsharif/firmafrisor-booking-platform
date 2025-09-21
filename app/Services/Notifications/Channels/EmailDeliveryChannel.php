<?php

namespace App\Services\Notifications\Channels;

use App\Models\Tenant\NotificationQueue;
use App\Models\Tenant\Customer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Email Delivery Channel
 *
 * Handles email delivery with proper error handling,
 * bounce management, and delivery tracking.
 */
class EmailDeliveryChannel
{
    /**
     * Send email notification
     */
    public function send(NotificationQueue $notification, array $content): array
    {
        try {
            $customer = $this->getCustomer($notification);
            if (!$customer) {
                return [
                    'success' => false,
                    'error' => 'Customer not found',
                    'error_code' => 'customer_not_found',
                ];
            }

            $emailAddress = $this->getCustomerEmail($customer);
            if (!$emailAddress) {
                return [
                    'success' => false,
                    'error' => 'Customer email not available',
                    'error_code' => 'email_not_available',
                ];
            }

            // Validate email address
            if (!filter_var($emailAddress, FILTER_VALIDATE_EMAIL)) {
                return [
                    'success' => false,
                    'error' => 'Invalid email address',
                    'error_code' => 'invalid_email',
                ];
            }

            // Create mailable
            $mailable = new NotificationEmail($notification, $content);

            // Send email
            Mail::to($emailAddress)->send($mailable);

            return [
                'success' => true,
                'provider' => config('mail.default'),
                'message_id' => $this->getMessageId(),
                'recipient' => $emailAddress,
                'payload_size' => strlen($content['email']['html'] ?? ''),
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $this->categorizeError($e),
                'error_details' => [
                    'exception_class' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
            ];
        }
    }

    /**
     * Get customer for notification
     */
    protected function getCustomer(NotificationQueue $notification): ?Customer
    {
        if ($notification->customer_id) {
            return Customer::find($notification->customer_id);
        }

        // For staff notifications, use staff email
        if ($notification->staff_id && $notification->staff) {
            return (object) [
                'id' => $notification->staff_id,
                'email' => $notification->staff->email,
                'name' => $notification->staff->name,
            ];
        }

        return null;
    }

    /**
     * Get customer email address (decrypted)
     */
    protected function getCustomerEmail($customer): ?string
    {
        if (is_object($customer) && isset($customer->email)) {
            return $customer->email;
        }

        // Handle encrypted email for customers
        if (method_exists($customer, 'getDecryptedEmail')) {
            return $customer->getDecryptedEmail();
        }

        return null;
    }

    /**
     * Get message ID for tracking
     */
    protected function getMessageId(): ?string
    {
        // This would depend on the mail driver being used
        // For now, generate a unique ID
        return 'msg_' . uniqid() . '@firmafrisor.dk';
    }

    /**
     * Categorize error for retry logic
     */
    protected function categorizeError(\Exception $e): string
    {
        $message = strtolower($e->getMessage());

        // Permanent failures
        if (str_contains($message, 'bounced') ||
            str_contains($message, 'rejected') ||
            str_contains($message, 'invalid email') ||
            str_contains($message, 'does not exist')) {
            return 'permanent_failure';
        }

        // Rate limiting
        if (str_contains($message, 'rate limit') ||
            str_contains($message, 'too many requests')) {
            return 'rate_limited';
        }

        // Temporary failures
        if (str_contains($message, 'timeout') ||
            str_contains($message, 'connection') ||
            str_contains($message, 'temporary')) {
            return 'temporary_failure';
        }

        return 'unknown_error';
    }
}

/**
 * Notification Email Mailable
 */
class NotificationEmail extends Mailable
{
    protected NotificationQueue $notification;
    protected array $content;

    public function __construct(NotificationQueue $notification, array $content)
    {
        $this->notification = $notification;
        $this->content = $content;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $fromEmail = config('mail.from.address');
        $fromName = $this->getTenantName();

        return new Envelope(
            from: new Address($fromEmail, $fromName),
            subject: $this->content['subject'] ?? 'Notification',
            tags: [$this->notification->type],
            metadata: [
                'notification_id' => $this->notification->uuid,
                'tenant_id' => $this->notification->tenant_id,
                'booking_id' => $this->notification->booking_id,
            ],
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $emailContent = $this->content['email'] ?? [];

        return new Content(
            htmlString: $emailContent['html'] ?? '',
            textString: $emailContent['text'] ?? '',
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        $attachments = [];

        // Add ICS file if available
        if (isset($this->content['email']['ics'])) {
            $ics = $this->content['email']['ics'];
            $attachments[] = Attachment::fromData(
                fn () => $ics['content'],
                $ics['filename']
            )->withMime($ics['mime_type']);
        }

        return $attachments;
    }

    /**
     * Get tenant name for "From" field
     */
    protected function getTenantName(): string
    {
        // Get tenant name from notification or use default
        return $this->notification->tenant->name ?? config('mail.from.name', 'Firmafrisør');
    }
}