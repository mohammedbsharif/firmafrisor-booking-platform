<?php

namespace Tests\Feature\Api;

use Tests\TestCase;
use App\Models\Tenant\User;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use App\Models\Tenant\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    protected $tenant;
    protected $user;
    protected $customer;
    protected $service;
    protected $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();

        $this->user = User::factory()->create(['role' => 'staff']);
        $this->customer = Customer::factory()->create();
        $this->service = Service::factory()->create([
            'duration_minutes' => 60,
            'price' => 500,
            'is_active' => true,
            'online_booking_enabled' => true,
        ]);
        $this->location = Location::factory()->create(['is_active' => true]);

        Sanctum::actingAs($this->user);
    }

    /** @test */
    public function it_can_list_bookings_with_pagination()
    {
        // Create test bookings
        Booking::factory()->count(25)->create();

        $response = $this->getJson('/api/bookings');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'booking_number',
                        'customer_id',
                        'service_id',
                        'location_id',
                        'start_time',
                        'end_time',
                        'status',
                        'total_amount',
                        'created_at',
                        'updated_at',
                    ]
                ],
                'links',
                'meta' => [
                    'current_page',
                    'total',
                    'per_page',
                ]
            ]);

        $this->assertEquals(15, count($response->json('data'))); // Default pagination
    }

    /** @test */
    public function it_can_filter_bookings_by_status()
    {
        Booking::factory()->create(['status' => 'confirmed']);
        Booking::factory()->create(['status' => 'cancelled']);
        Booking::factory()->create(['status' => 'completed']);

        $response = $this->getJson('/api/bookings?status=confirmed');

        $response->assertStatus(200);
        $this->assertEquals(1, count($response->json('data')));
        $this->assertEquals('confirmed', $response->json('data.0.status'));
    }

    /** @test */
    public function it_can_filter_bookings_by_date_range()
    {
        $futureBooking = Booking::factory()->create([
            'start_time' => now()->addDays(5)->setTime(10, 0),
        ]);

        $pastBooking = Booking::factory()->create([
            'start_time' => now()->subDays(5)->setTime(10, 0),
        ]);

        $response = $this->getJson('/api/bookings?start_date=' . now()->addDays(1)->format('Y-m-d'));

        $response->assertStatus(200);
        $bookingIds = collect($response->json('data'))->pluck('id');
        $this->assertContains($futureBooking->id, $bookingIds);
        $this->assertNotContains($pastBooking->id, $bookingIds);
    }

    /** @test */
    public function it_can_search_bookings_by_customer_name()
    {
        $customer1 = Customer::factory()->create(['name' => 'John Doe']);
        $customer2 = Customer::factory()->create(['name' => 'Jane Smith']);

        $booking1 = Booking::factory()->create(['customer_id' => $customer1->id]);
        $booking2 = Booking::factory()->create(['customer_id' => $customer2->id]);

        $response = $this->getJson('/api/bookings?search=John');

        $response->assertStatus(200);
        $bookingIds = collect($response->json('data'))->pluck('id');
        $this->assertContains($booking1->id, $bookingIds);
        $this->assertNotContains($booking2->id, $bookingIds);
    }

    /** @test */
    public function it_can_create_a_booking_successfully()
    {
        $startTime = now()->addDays(2)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        $bookingData = [
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
            'start_time' => $startTime->toISOString(),
            'end_time' => $endTime->toISOString(),
            'customer_notes' => 'Please use hypoallergenic products',
            'staff_notes' => 'Customer has sensitive skin',
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'booking_number',
                    'customer_id',
                    'service_id',
                    'location_id',
                    'start_time',
                    'end_time',
                    'status',
                    'total_amount',
                    'customer_notes',
                    'staff_notes',
                ]
            ]);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
            'customer_notes' => 'Please use hypoallergenic products',
        ]);
    }

    /** @test */
    public function it_validates_required_fields_when_creating_booking()
    {
        $response = $this->postJson('/api/bookings', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'customer_id',
                'service_id',
                'location_id',
                'start_time',
                'end_time',
            ]);
    }

    /** @test */
    public function it_validates_booking_time_constraints()
    {
        $pastTime = now()->subHour();

        $bookingData = [
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
            'start_time' => $pastTime->toISOString(),
            'end_time' => $pastTime->copy()->addHour()->toISOString(),
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    /** @test */
    public function it_validates_booking_duration_matches_service()
    {
        $startTime = now()->addDays(2)->setTime(10, 0);
        $wrongEndTime = $startTime->copy()->addMinutes(30); // Service is 60 minutes

        $bookingData = [
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
            'start_time' => $startTime->toISOString(),
            'end_time' => $wrongEndTime->toISOString(),
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['end_time']);
    }

    /** @test */
    public function it_prevents_double_booking_conflicts()
    {
        $startTime = now()->addDays(2)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Create existing booking
        Booking::factory()->create([
            'location_id' => $this->location->id,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'status' => 'confirmed',
        ]);

        $bookingData = [
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
            'start_time' => $startTime->toISOString(),
            'end_time' => $endTime->toISOString(),
        ];

        $response = $this->postJson('/api/bookings', $bookingData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    /** @test */
    public function it_can_retrieve_a_single_booking()
    {
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
        ]);

        $response = $this->getJson("/api/bookings/{$booking->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'booking_number',
                    'customer',
                    'service',
                    'location',
                    'assigned_staff',
                    'start_time',
                    'end_time',
                    'status',
                    'total_amount',
                ]
            ]);

        $this->assertEquals($booking->id, $response->json('data.id'));
    }

    /** @test */
    public function it_returns_404_for_nonexistent_booking()
    {
        $response = $this->getJson('/api/bookings/999999');

        $response->assertStatus(404);
    }

    /** @test */
    public function it_can_update_a_booking()
    {
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => 'pending',
        ]);

        $updateData = [
            'status' => 'confirmed',
            'staff_notes' => 'Customer confirmed via phone',
        ];

        $response = $this->putJson("/api/bookings/{$booking->id}", $updateData);

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals('confirmed', $booking->status);
        $this->assertEquals('Customer confirmed via phone', $booking->staff_notes);
    }

    /** @test */
    public function it_can_cancel_a_booking()
    {
        $booking = Booking::factory()->create([
            'start_time' => now()->addDays(2),
            'status' => 'confirmed',
        ]);

        $response = $this->patchJson("/api/bookings/{$booking->id}/cancel", [
            'reason' => 'Customer request',
        ]);

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals('cancelled', $booking->status);
    }

    /** @test */
    public function it_prevents_cancellation_within_cancellation_window()
    {
        $booking = Booking::factory()->create([
            'start_time' => now()->addHours(12), // Less than 24 hours
            'status' => 'confirmed',
        ]);

        $response = $this->patchJson("/api/bookings/{$booking->id}/cancel", [
            'reason' => 'Customer request',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'message' => 'Booking cannot be cancelled less than 24 hours before the appointment.',
            ]);
    }

    /** @test */
    public function it_can_reschedule_a_booking()
    {
        $booking = Booking::factory()->create([
            'start_time' => now()->addDays(3)->setTime(10, 0),
            'end_time' => now()->addDays(3)->setTime(11, 0),
            'status' => 'confirmed',
        ]);

        $newStartTime = now()->addDays(5)->setTime(14, 0);
        $newEndTime = $newStartTime->copy()->addHour();

        $response = $this->patchJson("/api/bookings/{$booking->id}/reschedule", [
            'start_time' => $newStartTime->toISOString(),
            'end_time' => $newEndTime->toISOString(),
        ]);

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals($newStartTime->format('Y-m-d H:i'), $booking->start_time->format('Y-m-d H:i'));
        $this->assertEquals(1, $booking->reschedule_count);
    }

    /** @test */
    public function it_can_mark_booking_as_completed()
    {
        $booking = Booking::factory()->create([
            'start_time' => now()->subHour(),
            'status' => 'confirmed',
        ]);

        $response = $this->patchJson("/api/bookings/{$booking->id}/complete", [
            'actual_duration' => 65,
            'staff_notes' => 'Service completed successfully',
        ]);

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals('completed', $booking->status);
        $this->assertEquals(65, $booking->actual_duration_minutes);
        $this->assertNotNull($booking->service_completed_at);
    }

    /** @test */
    public function it_can_mark_booking_as_no_show()
    {
        $booking = Booking::factory()->create([
            'start_time' => now()->subHour(),
            'status' => 'confirmed',
        ]);

        $response = $this->patchJson("/api/bookings/{$booking->id}/no-show");

        $response->assertStatus(200);

        $booking->refresh();
        $this->assertEquals('no_show', $booking->status);
    }

    /** @test */
    public function it_can_get_booking_statistics()
    {
        // Create bookings with different statuses
        Booking::factory()->create(['status' => 'confirmed', 'total_amount' => 500]);
        Booking::factory()->create(['status' => 'completed', 'total_amount' => 750]);
        Booking::factory()->create(['status' => 'cancelled', 'total_amount' => 600]);
        Booking::factory()->create(['status' => 'no_show', 'total_amount' => 400]);

        $response = $this->getJson('/api/bookings/statistics');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'total_bookings',
                    'confirmed_bookings',
                    'completed_bookings',
                    'cancelled_bookings',
                    'no_show_bookings',
                    'total_revenue',
                    'average_booking_value',
                    'cancellation_rate',
                    'no_show_rate',
                ]
            ]);

        $stats = $response->json('data');
        $this->assertEquals(4, $stats['total_bookings']);
        $this->assertEquals(1, $stats['confirmed_bookings']);
        $this->assertEquals(1, $stats['completed_bookings']);
        $this->assertEquals(1, $stats['cancelled_bookings']);
        $this->assertEquals(1, $stats['no_show_bookings']);
    }

    /** @test */
    public function it_requires_authentication_for_all_endpoints()
    {
        $this->withoutMiddleware()
            ->withoutExceptionHandling();

        auth()->logout();

        $endpoints = [
            'GET /api/bookings',
            'POST /api/bookings',
            'GET /api/bookings/1',
            'PUT /api/bookings/1',
            'DELETE /api/bookings/1',
            'PATCH /api/bookings/1/cancel',
            'PATCH /api/bookings/1/reschedule',
            'PATCH /api/bookings/1/complete',
            'GET /api/bookings/statistics',
        ];

        foreach ($endpoints as $endpoint) {
            [$method, $url] = explode(' ', $endpoint);

            $response = $this->json($method, $url);
            $response->assertStatus(401);
        }
    }

    /** @test */
    public function it_validates_staff_permissions_for_restricted_actions()
    {
        $viewerUser = User::factory()->create(['role' => 'viewer']);
        Sanctum::actingAs($viewerUser);

        $booking = Booking::factory()->create();

        // Viewer cannot update bookings
        $response = $this->putJson("/api/bookings/{$booking->id}", [
            'status' => 'confirmed',
        ]);
        $response->assertStatus(403);

        // Viewer cannot cancel bookings
        $response = $this->patchJson("/api/bookings/{$booking->id}/cancel", [
            'reason' => 'Test',
        ]);
        $response->assertStatus(403);

        // Viewer cannot complete bookings
        $response = $this->patchJson("/api/bookings/{$booking->id}/complete");
        $response->assertStatus(403);
    }

    /** @test */
    public function it_handles_concurrent_booking_attempts_gracefully()
    {
        $startTime = now()->addDays(2)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        $bookingData = [
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
            'start_time' => $startTime->toISOString(),
            'end_time' => $endTime->toISOString(),
        ];

        // Simulate concurrent requests
        $response1 = $this->postJson('/api/bookings', $bookingData);
        $response2 = $this->postJson('/api/bookings', $bookingData);

        // One should succeed, one should fail
        $this->assertTrue(
            ($response1->status() === 201 && $response2->status() === 422) ||
            ($response1->status() === 422 && $response2->status() === 201)
        );
    }

    /** @test */
    public function it_returns_proper_error_responses_for_invalid_data()
    {
        $response = $this->postJson('/api/bookings', [
            'customer_id' => 'invalid',
            'service_id' => 999999,
            'location_id' => 'not-a-number',
            'start_time' => 'invalid-date',
            'end_time' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonStructure([
                'message',
                'errors' => [
                    'customer_id',
                    'service_id',
                    'location_id',
                    'start_time',
                    'end_time',
                ]
            ]);
    }

    /** @test */
    public function it_includes_related_models_in_response_when_requested()
    {
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'location_id' => $this->location->id,
        ]);

        $response = $this->getJson("/api/bookings/{$booking->id}?include=customer,service,location");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'customer' => ['id', 'name', 'email'],
                    'service' => ['id', 'name', 'duration_minutes'],
                    'location' => ['id', 'name', 'address'],
                ]
            ]);
    }
}