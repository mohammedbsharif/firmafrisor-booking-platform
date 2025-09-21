<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use App\Models\Tenant\Location;
use App\Models\Tenant\ActionToken;
use App\Services\BookingService;
use App\Services\EmailService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class BookingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTestTenant();
        $this->seedTenantData();

        Mail::fake();
        Notification::fake();
    }

    /** @test */
    public function customer_can_create_booking_through_online_form()
    {
        $customer = Customer::factory()->create();
        $service = Service::factory()->create([
            'online_booking_enabled' => true,
            'duration' => 60,
            'price' => 400,
        ]);
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();

        $bookingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->addDays(3)->setHour(10)->setMinute(0)->format('Y-m-d H:i:s'),
            'notes' => 'First time customer',
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'data' => [
                'id',
                'booking_number',
                'status',
                'start_time',
                'end_time',
                'customer',
                'service',
                'staff',
                'location',
                'total_price',
            ]
        ]);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'status' => 'confirmed',
            'booking_source' => 'online',
        ]);

        // Verify confirmation email was sent
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $customer->email,
            'type' => 'booking_confirmation',
            'status' => 'sent',
        ]);

        // Verify action tokens were created
        $this->assertDatabaseHas('action_tokens', [
            'action' => 'reschedule',
            'tokenable_type' => Booking::class,
        ]);

        $this->assertDatabaseHas('action_tokens', [
            'action' => 'cancel',
            'tokenable_type' => Booking::class,
        ]);
    }

    /** @test */
    public function staff_can_create_booking_for_customer()
    {
        $staff = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $service = Service::factory()->create();
        $location = Location::factory()->create();

        $this->actingAsTenantUser($staff);

        $bookingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->addDays(2)->setHour(14)->setMinute(0)->format('Y-m-d H:i:s'),
            'notes' => 'Walk-in customer',
            'booking_source' => 'walk_in',
        ];

        $response = $this->postJson('/admin/bookings', $bookingData);

        $response->assertStatus(201);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $customer->id,
            'booking_source' => 'walk_in',
            'status' => 'confirmed',
        ]);

        $this->assertAuditLogExists('booking.created', [
            'user_id' => $staff->id,
        ]);
    }

    /** @test */
    public function customer_can_reschedule_booking_via_token()
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_time' => Carbon::now()->addDays(5)->setHour(10),
            'end_time' => Carbon::now()->addDays(5)->setHour(11),
        ]);

        $token = ActionToken::factory()->reschedule()->create([
            'tokenable_type' => Booking::class,
            'tokenable_id' => $booking->id,
        ]);

        $newStartTime = Carbon::now()->addDays(7)->setHour(14)->setMinute(0);
        $newEndTime = $newStartTime->copy()->addMinutes($booking->duration);

        $response = $this->postJson("/public/reschedule/{$token->token}", [
            'new_start_time' => $newStartTime->format('Y-m-d H:i:s'),
            'new_end_time' => $newEndTime->format('Y-m-d H:i:s'),
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'message' => 'Booking rescheduled successfully',
        ]);

        $booking->refresh();
        $this->assertEquals($newStartTime->format('Y-m-d H:i:s'), $booking->start_time->format('Y-m-d H:i:s'));
        $this->assertEquals($newEndTime->format('Y-m-d H:i:s'), $booking->end_time->format('Y-m-d H:i:s'));

        // Verify token was marked as used
        $token->refresh();
        $this->assertNotNull($token->used_at);
        $this->assertEquals(1, $token->uses_count);

        // Verify rescheduled email was sent
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_rescheduled',
            'status' => 'sent',
        ]);

        $this->assertAuditLogExists('booking.rescheduled', [
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function customer_can_cancel_booking_via_token()
    {
        $booking = Booking::factory()->confirmed()->create();

        $token = ActionToken::factory()->cancel()->create([
            'tokenable_type' => Booking::class,
            'tokenable_id' => $booking->id,
        ]);

        $response = $this->postJson("/public/cancel/{$token->token}", [
            'reason' => 'Customer schedule conflict',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'message' => 'Booking cancelled successfully',
        ]);

        $booking->refresh();
        $this->assertEquals('cancelled', $booking->status);
        $this->assertStringContainsString('Customer schedule conflict', $booking->internal_notes);

        // Verify token was marked as used
        $token->refresh();
        $this->assertNotNull($token->used_at);

        // Verify cancellation email was sent
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_cancelled',
            'status' => 'sent',
        ]);

        $this->assertAuditLogExists('booking.cancelled', [
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function staff_can_mark_booking_as_completed()
    {
        $staff = User::factory()->staff()->create();
        $booking = Booking::factory()->confirmed()->create([
            'user_id' => $staff->id,
            'start_time' => Carbon::now()->subMinutes(30),
            'end_time' => Carbon::now(),
        ]);

        $this->actingAsTenantUser($staff);

        $response = $this->patchJson("/admin/bookings/{$booking->id}/complete", [
            'notes' => 'Service completed successfully',
        ]);

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals('completed', $booking->status);
        $this->assertTrue($booking->feedback_requested);

        // Verify feedback request email was sent
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'feedback_request',
            'status' => 'sent',
        ]);

        $this->assertAuditLogExists('booking.completed', [
            'booking_id' => $booking->id,
            'user_id' => $staff->id,
        ]);
    }

    /** @test */
    public function staff_can_mark_customer_as_no_show()
    {
        $staff = User::factory()->staff()->create();
        $booking = Booking::factory()->confirmed()->create([
            'user_id' => $staff->id,
            'start_time' => Carbon::now()->subHour(),
            'end_time' => Carbon::now()->subMinutes(30),
        ]);

        $this->actingAsTenantUser($staff);

        $response = $this->patchJson("/admin/bookings/{$booking->id}/no-show");

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals('no_show', $booking->status);

        $this->assertAuditLogExists('booking.no_show', [
            'booking_id' => $booking->id,
            'user_id' => $staff->id,
        ]);
    }

    /** @test */
    public function customer_receives_automatic_reminder_email()
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_time' => Carbon::now()->addDay(),
            'reminder_sent' => false,
        ]);

        // Simulate the reminder job running
        $this->artisan('bookings:send-reminders');

        $booking->refresh();
        $this->assertTrue($booking->reminder_sent);

        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $booking->customer->email,
            'type' => 'booking_reminder',
            'status' => 'sent',
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function customer_can_provide_feedback_via_token()
    {
        $booking = Booking::factory()->completed()->create();

        $token = ActionToken::factory()->feedback()->create([
            'tokenable_type' => Booking::class,
            'tokenable_id' => $booking->id,
        ]);

        $response = $this->postJson("/public/feedback/{$token->token}", [
            'rating' => 5,
            'review' => 'Excellent service, very professional!',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'message' => 'Thank you for your feedback!',
        ]);

        $booking->refresh();
        $this->assertEquals(5, $booking->rating);
        $this->assertEquals('Excellent service, very professional!', $booking->review);

        // Verify token was marked as used
        $token->refresh();
        $this->assertNotNull($token->used_at);

        $this->assertAuditLogExists('booking.feedback_received', [
            'booking_id' => $booking->id,
        ]);
    }

    /** @test */
    public function system_prevents_double_booking_conflicts()
    {
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();
        $service = Service::factory()->create(['duration' => 60]);

        // Create existing booking
        $existingBooking = Booking::factory()->confirmed()->create([
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->addDays(3)->setHour(10),
            'end_time' => Carbon::now()->addDays(3)->setHour(11),
        ]);

        // Try to create conflicting booking
        $customer = Customer::factory()->create();

        $conflictingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->addDays(3)->setHour(10)->setMinute(30)->format('Y-m-d H:i:s'),
        ];

        $response = $this->postJson('/api/bookings', $conflictingData);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_time']);
        $response->assertJson([
            'message' => 'The requested time slot is not available.',
        ]);

        // Verify no booking was created
        $this->assertDatabaseMissing('bookings', [
            'customer_id' => $customer->id,
            'start_time' => $conflictingData['start_time'],
        ]);
    }

    /** @test */
    public function system_validates_business_hours()
    {
        $location = Location::factory()->create([
            'business_hours' => [
                'sunday' => ['closed', 'closed'],
                'monday' => ['09:00', '17:00'],
            ],
        ]);

        $customer = Customer::factory()->create();
        $service = Service::factory()->create();
        $staff = User::factory()->staff()->create();

        // Try to book on Sunday (closed)
        $sundayBooking = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->next(Carbon::SUNDAY)->setHour(10)->format('Y-m-d H:i:s'),
        ];

        $response = $this->postJson('/api/bookings', $sundayBooking);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_time']);

        // Try to book outside business hours
        $lateBooking = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->next(Carbon::MONDAY)->setHour(20)->format('Y-m-d H:i:s'),
        ];

        $response = $this->postJson('/api/bookings', $lateBooking);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_time']);
    }

    /** @test */
    public function customer_can_view_their_booking_history()
    {
        $customer = Customer::factory()->create();

        $pastBookings = Booking::factory()->count(3)->past()->create([
            'customer_id' => $customer->id,
        ]);

        $upcomingBookings = Booking::factory()->count(2)->upcoming()->create([
            'customer_id' => $customer->id,
        ]);

        $response = $this->getJson("/api/customers/{$customer->id}/bookings");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'upcoming' => [
                    '*' => [
                        'id',
                        'booking_number',
                        'start_time',
                        'service',
                        'staff',
                        'status',
                    ]
                ],
                'past' => [
                    '*' => [
                        'id',
                        'booking_number',
                        'start_time',
                        'service',
                        'staff',
                        'status',
                        'rating',
                        'review',
                    ]
                ],
            ]
        ]);

        $responseData = $response->json('data');
        $this->assertCount(2, $responseData['upcoming']);
        $this->assertCount(3, $responseData['past']);
    }

    /** @test */
    public function expired_tokens_cannot_be_used()
    {
        $booking = Booking::factory()->confirmed()->create();

        $expiredToken = ActionToken::factory()->reschedule()->expired()->create([
            'tokenable_type' => Booking::class,
            'tokenable_id' => $booking->id,
        ]);

        $response = $this->postJson("/public/reschedule/{$expiredToken->token}", [
            'new_start_time' => Carbon::now()->addDays(7)->setHour(14)->format('Y-m-d H:i:s'),
        ]);

        $response->assertStatus(410);
        $response->assertJson([
            'message' => 'This link has expired.',
        ]);

        // Verify booking was not modified
        $booking->refresh();
        $this->assertNotEquals(Carbon::now()->addDays(7)->setHour(14)->format('Y-m-d H:i:s'), $booking->start_time->format('Y-m-d H:i:s'));
    }

    /** @test */
    public function booking_automatically_confirms_for_returning_customers()
    {
        $customer = Customer::factory()->regularCustomer()->create();
        $service = Service::factory()->create();
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();

        $bookingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->addDays(3)->setHour(10)->format('Y-m-d H:i:s'),
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(201);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $customer->id,
            'status' => 'confirmed', // Should auto-confirm for regular customers
        ]);
    }

    /** @test */
    public function new_customer_booking_requires_confirmation()
    {
        $customer = Customer::factory()->newCustomer()->create();
        $service = Service::factory()->consultationRequired()->create();
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();

        $bookingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->addDays(3)->setHour(10)->format('Y-m-d H:i:s'),
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(201);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $customer->id,
            'status' => 'pending', // Should require confirmation for new customers
        ]);
    }
}