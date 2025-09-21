<?php

namespace App\Mail;

use App\Models\Tenant\Booking;
use App\Models\Tenant\ActionToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;
use Carbon\Carbon;

class BookingRescheduledMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $booking;
    public $originalData;
    public $actionToken;
    public $icsContent;
    public $branding;

    /**
     * Create a new message instance.
     */
    public function __construct(Booking $booking, array $originalDetails, ActionToken $actionToken = null, string $icsContent = null, array $branding = null)
    {
        $this->booking = $booking;
        $this->originalData = $originalDetails;
        $this->actionToken = $actionToken;
        $this->icsContent = $icsContent ?? $this->generateICSContent();
        $this->branding = $branding ?? [];
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $businessName = $this->branding['business_name'] ?? tenant('name') ?? 'Firmafrisør';

        return new Envelope(
            subject: 'Ændring af booking - ' . $this->booking->booking_number . ' - ' . $businessName,
            from: $this->branding['contact_email'] ?? tenant('email') ?? 'noreply@firmafrisor.dk',
            replyTo: $this->branding['contact_email'] ?? tenant('email') ?? 'kontakt@firmafrisor.dk',
            tags: ['booking', 'rescheduled'],
            metadata: [
                'booking_id' => $this->booking->id,
                'customer_id' => $this->booking->customer_id,
                'tenant_id' => tenant('id'),
            ],
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.booking.rescheduled',
            text: 'emails.booking.rescheduled-text',
            with: [
                'booking' => $this->booking,
                'customer' => $this->booking->customer,
                'service' => $this->booking->service,
                'location' => $this->booking->location,
                'staff' => $this->booking->assignedStaff,
                'business' => tenant(),
                'branding' => $this->branding,
                'originalStartTime' => $this->originalData['start_time'],
                'originalEndTime' => $this->originalData['end_time'],
                'newStartTime' => $this->booking->start_time,
                'newEndTime' => $this->booking->end_time,
                'actionUrls' => $this->getActionUrls(),
                'tokenExpiry' => $this->actionToken?->expires_at,
            ],
        );
    }

    /**
     * Get action URLs from the token
     */
    protected function getActionUrls(): array
    {
        if (!$this->actionToken) {
            return [];
        }

        return $this->actionToken->getActionUrls();
    }

    /**
     * Generate ICS calendar content
     */
    protected function generateICSContent(): string
    {
        $startTime = $this->booking->start_time->format('Ymd\THis\Z');
        $endTime = $this->booking->end_time->format('Ymd\THis\Z');
        $now = now()->format('Ymd\THis\Z');
        $businessName = $this->branding['business_name'] ?? tenant('name') ?? 'Firmafrisør';

        return "BEGIN:VCALENDAR\r\n" .
               "VERSION:2.0\r\n" .
               "PRODID:-//{$businessName}//Booking System//DA\r\n" .
               "METHOD:REQUEST\r\n" .
               "BEGIN:VEVENT\r\n" .
               "UID:booking-{$this->booking->id}@" . parse_url(config('app.url'), PHP_URL_HOST) . "\r\n" .
               "DTSTAMP:{$now}\r\n" .
               "DTSTART:{$startTime}\r\n" .
               "DTEND:{$endTime}\r\n" .
               "SUMMARY:{$this->booking->service->name}\r\n" .
               "DESCRIPTION:Booking {$this->booking->booking_number} (flyttet)\r\n" .
               "LOCATION:" . ($this->booking->location->name ?? '') . "\r\n" .
               "STATUS:CONFIRMED\r\n" .
               "SEQUENCE:1\r\n" .
               "END:VEVENT\r\n" .
               "END:VCALENDAR\r\n";
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        $attachments = [];

        if ($this->icsContent) {
            $attachments[] = Attachment::fromData(function () {
                return $this->icsContent;
            }, 'booking-updated-' . $this->booking->booking_number . '.ics')
            ->withMime('text/calendar')
            ->as('booking-updated-' . $this->booking->booking_number . '.ics');
        }

        return $attachments;
    }
}