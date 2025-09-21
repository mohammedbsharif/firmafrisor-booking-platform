<?php

namespace App\Mail;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;

class BookingReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $booking;
    public $reminder;
    public $icsContent;
    public $branding;

    /**
     * Create a new message instance.
     */
    public function __construct(Booking $booking, int $hoursAhead = 24, string $icsContent = null, array $branding = null, Reminder $reminder = null)
    {
        $this->booking = $booking;
        $this->reminder = $reminder;
        $this->icsContent = $icsContent;
        $this->branding = $branding ?? [];
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $hoursUntil = now()->diffInHours($this->booking->start_time);
        $timeframe = $hoursUntil <= 2 ? 'snart' : 'i morgen';
        $businessName = $this->branding['business_name'] ?? tenant('name') ?? 'Firmafrisør';

        return new Envelope(
            subject: "Påmindelse: Dit besøg {$timeframe} - {$businessName}",
            from: $this->branding['contact_email'] ?? tenant('email') ?? 'noreply@firmafrisor.dk',
            replyTo: $this->branding['contact_email'] ?? tenant('email') ?? 'kontakt@firmafrisor.dk',
            tags: ['booking', 'reminder'],
            metadata: [
                'booking_id' => $this->booking->id,
                'customer_id' => $this->booking->customer_id,
                'reminder_id' => $this->reminder?->id,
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
            view: 'emails.booking.reminder',
            text: 'emails.booking.reminder-text',
            with: [
                'booking' => $this->booking,
                'customer' => $this->booking->customer,
                'service' => $this->booking->service,
                'location' => $this->booking->location,
                'staff' => $this->booking->assignedStaff,
                'business' => tenant(),
                'branding' => $this->branding,
                'reminder' => $this->reminder,
                'hoursUntil' => now()->diffInHours($this->booking->start_time),
                'cancellationUrl' => $this->generateCancellationUrl(),
                'rescheduleUrl' => $this->generateRescheduleUrl(),
                'directionsUrl' => $this->generateDirectionsUrl(),
            ],
        );
    }

    /**
     * Generate cancellation URL with token
     */
    protected function generateCancellationUrl(): string
    {
        $token = $this->booking->actionTokens()
            ->where('action_type', 'cancel')
            ->where('expires_at', '>', now())
            ->first();

        if (!$token) {
            $token = $this->booking->actionTokens()->create([
                'token' => bin2hex(random_bytes(32)),
                'action_type' => 'cancel',
                'expires_at' => now()->addDays(30),
            ]);
        }

        return route('tenant.booking.cancel', [
            'booking' => $this->booking->id,
            'token' => $token->token,
        ]);
    }

    /**
     * Generate reschedule URL with token
     */
    protected function generateRescheduleUrl(): string
    {
        $token = $this->booking->actionTokens()
            ->where('action_type', 'reschedule')
            ->where('expires_at', '>', now())
            ->first();

        if (!$token) {
            $token = $this->booking->actionTokens()->create([
                'token' => bin2hex(random_bytes(32)),
                'action_type' => 'reschedule',
                'expires_at' => now()->addDays(30),
            ]);
        }

        return route('tenant.booking.reschedule', [
            'booking' => $this->booking->id,
            'token' => $token->token,
        ]);
    }

    /**
     * Generate directions URL to location
     */
    protected function generateDirectionsUrl(): ?string
    {
        $location = $this->booking->location;

        if ($location->latitude && $location->longitude) {
            return "https://www.google.com/maps/dir/?api=1&destination={$location->latitude},{$location->longitude}";
        }

        if ($location->full_address) {
            return "https://www.google.com/maps/dir/?api=1&destination=" . urlencode($location->full_address);
        }

        return null;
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
            }, 'reminder-' . $this->booking->booking_number . '.ics')
            ->withMime('text/calendar')
            ->as('reminder-' . $this->booking->booking_number . '.ics');
        }

        return $attachments;
    }
}