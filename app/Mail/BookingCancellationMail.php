<?php

namespace App\Mail;

use App\Models\Tenant\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;

class BookingCancellationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $booking;
    public $originalDetails;
    public $refundInfo;
    public $icsContent;
    public $branding;

    /**
     * Create a new message instance.
     */
    public function __construct(Booking $booking, array $originalDetails, array $refundInfo = null, string $icsContent = null, array $branding = null)
    {
        $this->booking = $booking;
        $this->originalDetails = $originalDetails;
        $this->refundInfo = $refundInfo ?? [];
        $this->icsContent = $icsContent ?? $this->generateCancellationICS();
        $this->branding = $branding ?? [];
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $businessName = $this->branding['business_name'] ?? tenant('name') ?? 'Firmafrisør';

        return new Envelope(
            subject: 'Afbestilling af booking - ' . $this->booking->booking_number . ' - ' . $businessName,
            from: $this->branding['contact_email'] ?? tenant('email') ?? 'noreply@firmafrisor.dk',
            replyTo: $this->branding['contact_email'] ?? tenant('email') ?? 'kontakt@firmafrisor.dk',
            tags: ['booking', 'cancelled'],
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
            view: 'emails.booking.cancelled',
            text: 'emails.booking.cancelled-text',
            with: [
                'booking' => $this->booking,
                'customer' => $this->booking->customer,
                'service' => $this->booking->service,
                'location' => $this->booking->location,
                'staff' => $this->booking->assignedStaff,
                'business' => tenant(),
                'branding' => $this->branding,
                'originalDetails' => $this->originalDetails,
                'refundInfo' => $this->refundInfo,
                'rebookUrl' => $this->generateRebookUrl(),
            ],
        );
    }

    /**
     * Generate rebook URL
     */
    protected function generateRebookUrl(): string
    {
        return route('tenant.booking.index', [
            'service' => $this->booking->service_id,
            'location' => $this->booking->location_id,
        ]);
    }

    /**
     * Generate ICS cancellation content
     */
    protected function generateCancellationICS(): string
    {
        $startTime = $this->originalDetails['start_time']->format('Ymd\THis\Z');
        $endTime = $this->originalDetails['end_time']->format('Ymd\THis\Z');
        $now = now()->format('Ymd\THis\Z');
        $businessName = $this->branding['business_name'] ?? tenant('name') ?? 'Firmafrisør';

        return "BEGIN:VCALENDAR\r\n" .
               "VERSION:2.0\r\n" .
               "PRODID:-//{$businessName}//Booking System//DA\r\n" .
               "METHOD:CANCEL\r\n" .
               "BEGIN:VEVENT\r\n" .
               "UID:booking-{$this->booking->id}@" . parse_url(config('app.url'), PHP_URL_HOST) . "\r\n" .
               "DTSTAMP:{$now}\r\n" .
               "DTSTART:{$startTime}\r\n" .
               "DTEND:{$endTime}\r\n" .
               "SUMMARY:AFLYST: {$this->booking->service->name}\r\n" .
               "DESCRIPTION:Booking {$this->booking->booking_number} er aflyst.\r\n" .
               "STATUS:CANCELLED\r\n" .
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
            }, 'booking-cancelled-' . $this->booking->booking_number . '.ics')
            ->withMime('text/calendar')
            ->as('booking-cancelled-' . $this->booking->booking_number . '.ics');
        }

        return $attachments;
    }
}