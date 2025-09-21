<?php

namespace App\Mail;

use App\Models\Tenant\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingFollowUpMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $booking;
    public $branding;

    /**
     * Create a new message instance.
     */
    public function __construct(Booking $booking, array $branding = null)
    {
        $this->booking = $booking;
        $this->branding = $branding ?? [];
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $businessName = $this->branding['business_name'] ?? tenant('name') ?? 'Firmafrisør';

        return new Envelope(
            subject: 'Tak for dit besøg! - ' . $businessName,
            from: $this->branding['contact_email'] ?? tenant('email') ?? 'noreply@firmafrisor.dk',
            replyTo: $this->branding['contact_email'] ?? tenant('email') ?? 'kontakt@firmafrisor.dk',
            tags: ['booking', 'follow-up', 'feedback'],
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
            view: 'emails.booking.follow-up',
            text: 'emails.booking.follow-up-text',
            with: [
                'booking' => $this->booking,
                'customer' => $this->booking->customer,
                'service' => $this->booking->service,
                'location' => $this->booking->location,
                'staff' => $this->booking->assignedStaff,
                'business' => tenant(),
                'branding' => $this->branding,
                'feedbackUrl' => $this->generateFeedbackUrl(),
                'rebookUrl' => $this->generateRebookUrl(),
                'unsubscribeUrl' => $this->generateUnsubscribeUrl(),
                'aftercareInstructions' => $this->booking->service->aftercare_instructions ?? null,
            ],
        );
    }

    /**
     * Generate feedback URL with token
     */
    protected function generateFeedbackUrl(): string
    {
        $token = $this->booking->actionTokens()
            ->where('action_type', 'feedback')
            ->where('expires_at', '>', now())
            ->first();

        if (!$token) {
            $token = $this->booking->actionTokens()->create([
                'token' => bin2hex(random_bytes(32)),
                'action_type' => 'feedback',
                'expires_at' => now()->addDays(30),
            ]);
        }

        return route('tenant.booking.feedback', [
            'booking' => $this->booking->id,
            'token' => $token->token,
        ]);
    }

    /**
     * Generate rebook URL
     */
    protected function generateRebookUrl(): string
    {
        return route('tenant.booking.create', [
            'service' => $this->booking->service_id,
            'location' => $this->booking->location_id,
            'staff' => $this->booking->assigned_staff_id,
        ]);
    }

    /**
     * Generate unsubscribe URL
     */
    protected function generateUnsubscribeUrl(): string
    {
        $token = $this->booking->actionTokens()
            ->where('action_type', 'unsubscribe')
            ->where('expires_at', '>', now())
            ->first();

        if (!$token) {
            $token = $this->booking->actionTokens()->create([
                'token' => bin2hex(random_bytes(32)),
                'action_type' => 'unsubscribe',
                'expires_at' => now()->addYears(5), // Long expiry for unsubscribe
            ]);
        }

        return route('tenant.email.unsubscribe', [
            'customer' => $this->booking->customer_id,
            'token' => $token->token,
        ]);
    }
}