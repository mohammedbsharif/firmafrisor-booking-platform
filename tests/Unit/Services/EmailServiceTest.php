<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\EmailService;
use App\Services\IcsGenerator;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\User;
use App\Models\Tenant\EmailLog;
use App\Models\Tenant\NotificationTemplate;
use App\Mail\BookingConfirmation;
use App\Mail\BookingReminder;
use App\Mail\BookingCancelled;
use App\Mail\FeedbackRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;

class EmailServiceTest extends TestCase
{
    use RefreshDatabase;

    private EmailService $emailService;
    private $icsGenerator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestTenant();

        $this->icsGenerator = Mockery::mock(IcsGenerator::class);
        $this->emailService = new EmailService($this->icsGenerator);

        Mail::fake();
        Queue::fake();
    }

    /** @test */
    public function it_can_send_booking_confirmation_email()
    {
        $booking = Booking::factory()->confirmed()->create();
        $icsContent = 'BEGIN:VCALENDAR...END:VCALENDAR';

        $this->icsGenerator
            ->shouldReceive('generateForBooking')
            ->with($booking)
            ->once()
            ->andReturn($icsContent);

        $result = $this->emailService->sendBookingConfirmation($booking);

        $this->assertTrue($result);

        Mail::assertSent(BookingConfirmation::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->customer->email) &&
                   $mail->booking->id === $booking->id;
        });

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_confirmation',
            'status' => 'sent',
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function it_can_send_booking_reminder_email()
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_time' => now()->addDay(),
        ]);

        $result = $this->emailService->sendBookingReminder($booking);

        $this->assertTrue($result);

        Mail::assertSent(BookingReminder::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->customer->email) &&
                   $mail->booking->id === $booking->id;
        });

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_reminder',
            'status' => 'sent',
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function it_can_send_booking_cancellation_email()
    {
        $booking = Booking::factory()->cancelled()->create();
        $reason = 'Customer requested cancellation';

        $result = $this->emailService->sendBookingCancelled($booking, $reason);

        $this->assertTrue($result);

        Mail::assertSent(BookingCancelled::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->customer->email) &&
                   $mail->booking->id === $booking->id;
        });

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_cancelled',
            'status' => 'sent',
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function it_can_send_feedback_request_email()
    {
        $booking = Booking::factory()->completed()->create();

        $result = $this->emailService->sendFeedbackRequest($booking);

        $this->assertTrue($result);

        Mail::assertSent(FeedbackRequest::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->customer->email) &&
                   $mail->booking->id === $booking->id;
        });

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'feedback_request',
            'status' => 'sent',
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function it_respects_customer_email_preferences()
    {
        $customer = Customer::factory()->create([
            'preferences' => [
                'communication_preference' => 'sms', // No email
            ],
        ]);

        $booking = Booking::factory()->confirmed()->create([
            'customer_id' => $customer->id,
        ]);

        $result = $this->emailService->sendBookingConfirmation($booking);

        $this->assertFalse($result);

        Mail::assertNotSent(BookingConfirmation::class);

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $customer->email,
            'type' => 'booking_confirmation',
            'status' => 'skipped',
            'reason' => 'customer_preference',
        ]);
    }

    /** @test */
    public function it_handles_email_sending_failures()
    {
        $booking = Booking::factory()->confirmed()->create();

        // Mock mail failure
        Mail::shouldReceive('to')
            ->andThrow(new \Exception('SMTP connection failed'));

        $result = $this->emailService->sendBookingConfirmation($booking);

        $this->assertFalse($result);

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_confirmation',
            'status' => 'failed',
        ]);
    }

    /** @test */
    public function it_can_send_bulk_reminders()
    {
        $bookings = Booking::factory()->count(5)->confirmed()->create([
            'start_time' => now()->addDay(),
            'reminder_sent' => false,
        ]);

        $results = $this->emailService->sendBulkReminders($bookings);

        $this->assertCount(5, $results);
        $this->assertTrue($results->every(fn($result) => $result === true));

        Mail::assertSent(BookingReminder::class, 5);

        foreach ($bookings as $booking) {
            $this->assertDatabaseHas('email_logs', [
                'recipient_email' => $booking->customer->email,
                'type' => 'booking_reminder',
                'status' => 'sent',
                'booking_id' => $booking->id,
            ]);
        }
    }

    /** @test */
    public function it_can_use_custom_email_templates()
    {
        $template = NotificationTemplate::factory()->create([
            'type' => 'booking_confirmation',
            'channel' => 'email',
            'subject' => 'Custom Confirmation Subject',
            'content' => 'Dear {{customer_name}}, your booking is confirmed!',
            'is_active' => true,
        ]);

        $booking = Booking::factory()->confirmed()->create();

        $result = $this->emailService->sendBookingConfirmation($booking, $template);

        $this->assertTrue($result);

        Mail::assertSent(BookingConfirmation::class, function ($mail) use ($booking) {
            return $mail->hasTo($booking->customer->email) &&
                   str_contains($mail->render(), $booking->customer->first_name);
        });
    }

    /** @test */
    public function it_processes_email_template_variables()
    {
        $booking = Booking::factory()->confirmed()->create();
        $template = 'Hello {{customer_name}}, your appointment on {{booking_date}} is confirmed.';

        $processedContent = $this->emailService->processTemplateVariables($template, $booking);

        $this->assertStringContainsString($booking->customer->first_name, $processedContent);
        $this->assertStringContainsString($booking->start_time->format('Y-m-d'), $processedContent);
        $this->assertStringNotContainsString('{{customer_name}}', $processedContent);
        $this->assertStringNotContainsString('{{booking_date}}', $processedContent);
    }

    /** @test */
    public function it_can_queue_emails_for_later_delivery()
    {
        $booking = Booking::factory()->confirmed()->create();

        $result = $this->emailService->queueBookingConfirmation($booking, now()->addMinutes(5));

        $this->assertTrue($result);

        Queue::assertPushed(\App\Jobs\SendBookingConfirmationEmail::class, function ($job) use ($booking) {
            return $job->booking->id === $booking->id;
        });

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_confirmation',
            'status' => 'queued',
        ]);
    }

    /** @test */
    public function it_tracks_email_opens_and_clicks()
    {
        $booking = Booking::factory()->confirmed()->create();
        $emailLog = EmailLog::factory()->create([
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_confirmation',
            'booking_id' => $booking->id,
            'tracking_id' => 'track-123',
        ]);

        // Simulate email open
        $this->emailService->trackEmailOpen($emailLog->tracking_id);

        $emailLog->refresh();
        $this->assertNotNull($emailLog->opened_at);
        $this->assertEquals(1, $emailLog->open_count);

        // Simulate click
        $this->emailService->trackEmailClick($emailLog->tracking_id, 'https://example.com/reschedule');

        $emailLog->refresh();
        $this->assertNotNull($emailLog->clicked_at);
        $this->assertEquals(1, $emailLog->click_count);
    }

    /** @test */
    public function it_can_generate_unsubscribe_links()
    {
        $customer = Customer::factory()->create();

        $unsubscribeUrl = $this->emailService->generateUnsubscribeUrl($customer, 'marketing');

        $this->assertStringContainsString('unsubscribe', $unsubscribeUrl);
        $this->assertStringContainsString($customer->id, $unsubscribeUrl);
        $this->assertStringContainsString('marketing', $unsubscribeUrl);
    }

    /** @test */
    public function it_respects_daily_email_limits()
    {
        $customer = Customer::factory()->create();

        // Create 20 email logs for today (simulate reaching daily limit)
        EmailLog::factory()->count(20)->create([
            'recipient_email' => $customer->email,
            'created_at' => now(),
        ]);

        $booking = Booking::factory()->confirmed()->create([
            'customer_id' => $customer->id,
        ]);

        $result = $this->emailService->sendBookingConfirmation($booking);

        $this->assertFalse($result);

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $customer->email,
            'type' => 'booking_confirmation',
            'status' => 'skipped',
            'reason' => 'daily_limit_exceeded',
        ]);
    }

    /** @test */
    public function it_can_send_custom_email_campaigns()
    {
        $customers = Customer::factory()->count(3)->create([
            'marketing_consent' => true,
        ]);

        $campaign = [
            'subject' => 'Special Offer This Month!',
            'content' => 'Get 20% off your next appointment',
            'type' => 'marketing',
        ];

        $results = $this->emailService->sendCampaign($customers, $campaign);

        $this->assertCount(3, $results);

        foreach ($customers as $customer) {
            $this->assertDatabaseHas('email_logs', [
                'recipient_email' => $customer->email,
                'type' => 'marketing',
                'status' => 'sent',
            ]);
        }
    }

    /** @test */
    public function it_excludes_unsubscribed_customers_from_marketing()
    {
        $subscribedCustomer = Customer::factory()->create([
            'marketing_consent' => true,
        ]);

        $unsubscribedCustomer = Customer::factory()->create([
            'marketing_consent' => false,
        ]);

        $customers = collect([$subscribedCustomer, $unsubscribedCustomer]);

        $campaign = [
            'subject' => 'Marketing Email',
            'content' => 'Special offer!',
            'type' => 'marketing',
        ];

        $results = $this->emailService->sendCampaign($customers, $campaign);

        $this->assertCount(1, $results); // Only one email sent

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $subscribedCustomer->email,
            'type' => 'marketing',
            'status' => 'sent',
        ]);

        $this->assertDatabaseMissing('email_logs', [
            'recipient_email' => $unsubscribedCustomer->email,
            'type' => 'marketing',
        ]);
    }

    /** @test */
    public function it_validates_email_addresses_before_sending()
    {
        $customer = Customer::factory()->create([
            'email' => 'invalid-email-address',
        ]);

        $booking = Booking::factory()->confirmed()->create([
            'customer_id' => $customer->id,
        ]);

        $result = $this->emailService->sendBookingConfirmation($booking);

        $this->assertFalse($result);

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => 'invalid-email-address',
            'type' => 'booking_confirmation',
            'status' => 'failed',
            'reason' => 'invalid_email',
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}