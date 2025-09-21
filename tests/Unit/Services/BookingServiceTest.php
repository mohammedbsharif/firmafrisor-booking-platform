<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\BookingService;
use App\Services\Availability\AvailabilityEngine;
use App\Services\EmailService;
use App\Services\TokenService;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use App\Models\Tenant\Location;
use App\Models\Tenant\ActionToken;
use App\Exceptions\BookingConflictException;
use App\Exceptions\BookingValidationException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;

class BookingServiceTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $bookingService;
    private $availabilityEngine;
    private $emailService;
    private $tokenService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestTenant();

        // Mock dependencies
        $this->availabilityEngine = Mockery::mock(AvailabilityEngine::class);
        $this->emailService = Mockery::mock(EmailService::class);
        $this->tokenService = Mockery::mock(TokenService::class);

        $this->bookingService = new BookingService(
            $this->availabilityEngine,
            $this->emailService,
            $this->tokenService
        );
    }

    /** @test */
    public function it_can_create_a_booking_successfully()
    {
        $customer = Customer::factory()->create();
        $service = Service::factory()->create(['duration' => 60]);
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();

        $startTime = Carbon::now()->addDay()->setHour(10)->setMinute(0);
        $endTime = $startTime->copy()->addMinutes(60);

        $bookingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'notes' => 'Test booking',
        ];

        // Mock availability check
        $this->availabilityEngine
            ->shouldReceive('isSlotAvailable')
            ->with($staff->id, $startTime, $endTime, $location->id)
            ->once()
            ->andReturn(true);

        // Mock email confirmation
        $this->emailService
            ->shouldReceive('sendBookingConfirmation')
            ->once()
            ->andReturn(true);

        // Mock token generation
        $this->tokenService
            ->shouldReceive('generateActionToken')
            ->twice() // reschedule and cancel tokens
            ->andReturn('mock-token');

        $booking = $this->bookingService->createBooking($bookingData);

        $this->assertInstanceOf(Booking::class, $booking);
        $this->assertEquals($customer->id, $booking->customer_id);
        $this->assertEquals($service->id, $booking->service_id);
        $this->assertEquals($staff->id, $booking->user_id);
        $this->assertEquals('confirmed', $booking->status);
        $this->assertNotNull($booking->booking_number);
        $this->assertTrue($booking->confirmation_sent);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $customer->id,
            'booking_number' => $booking->booking_number,
            'status' => 'confirmed',
        ]);
    }

    /** @test */
    public function it_throws_exception_when_slot_is_not_available()
    {
        $customer = Customer::factory()->create();
        $service = Service::factory()->create();
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();

        $startTime = Carbon::now()->addDay()->setHour(10)->setMinute(0);
        $endTime = $startTime->copy()->addMinutes(60);

        $bookingData = [
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'user_id' => $staff->id,
            'location_id' => $location->id,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ];

        // Mock availability check to return false
        $this->availabilityEngine
            ->shouldReceive('isSlotAvailable')
            ->with($staff->id, $startTime, $endTime, $location->id)
            ->once()
            ->andReturn(false);

        $this->expectException(BookingConflictException::class);
        $this->expectExceptionMessage('The requested time slot is not available');

        $this->bookingService->createBooking($bookingData);
    }

    /** @test */
    public function it_validates_booking_data_before_creation()
    {
        $bookingData = [
            'customer_id' => 999, // Non-existent customer
            'service_id' => 999,  // Non-existent service
            'user_id' => 999,     // Non-existent staff
            'location_id' => 999, // Non-existent location
            'start_time' => Carbon::now()->subDay(), // Past date
            'end_time' => Carbon::now()->subDay()->addHour(),
        ];

        $this->expectException(BookingValidationException::class);

        $this->bookingService->createBooking($bookingData);
    }

    /** @test */
    public function it_can_reschedule_a_booking_successfully()
    {
        $booking = Booking::factory()->confirmed()->create();
        $newStartTime = Carbon::now()->addDays(2)->setHour(14)->setMinute(0);
        $newEndTime = $newStartTime->copy()->addMinutes($booking->duration);

        // Mock availability check for new time
        $this->availabilityEngine
            ->shouldReceive('isSlotAvailable')
            ->with($booking->user_id, $newStartTime, $newEndTime, $booking->location_id, $booking->id)
            ->once()
            ->andReturn(true);

        // Mock email notification
        $this->emailService
            ->shouldReceive('sendBookingRescheduled')
            ->once()
            ->andReturn(true);

        $rescheduledBooking = $this->bookingService->rescheduleBooking(
            $booking->id,
            $newStartTime,
            $newEndTime
        );

        $this->assertEquals($newStartTime->format('Y-m-d H:i:s'), $rescheduledBooking->start_time->format('Y-m-d H:i:s'));
        $this->assertEquals($newEndTime->format('Y-m-d H:i:s'), $rescheduledBooking->end_time->format('Y-m-d H:i:s'));
        $this->assertEquals('confirmed', $rescheduledBooking->status);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'start_time' => $newStartTime,
            'end_time' => $newEndTime,
        ]);
    }

    /** @test */
    public function it_can_cancel_a_booking_successfully()
    {
        $booking = Booking::factory()->confirmed()->create();
        $reason = 'Customer requested cancellation';

        // Mock email notification
        $this->emailService
            ->shouldReceive('sendBookingCancelled')
            ->once()
            ->andReturn(true);

        $cancelledBooking = $this->bookingService->cancelBooking($booking->id, $reason);

        $this->assertEquals('cancelled', $cancelledBooking->status);
        $this->assertStringContainsString($reason, $cancelledBooking->internal_notes);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
        ]);
    }

    /** @test */
    public function it_can_mark_booking_as_completed()
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_time' => Carbon::now()->subHour(),
            'end_time' => Carbon::now(),
        ]);

        // Mock token generation for feedback
        $this->tokenService
            ->shouldReceive('generateActionToken')
            ->once()
            ->andReturn('feedback-token');

        // Mock email for feedback request
        $this->emailService
            ->shouldReceive('sendFeedbackRequest')
            ->once()
            ->andReturn(true);

        $completedBooking = $this->bookingService->completeBooking($booking->id);

        $this->assertEquals('completed', $completedBooking->status);
        $this->assertTrue($completedBooking->feedback_requested);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'completed',
            'feedback_requested' => true,
        ]);
    }

    /** @test */
    public function it_can_mark_booking_as_no_show()
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_time' => Carbon::now()->subHour(),
            'end_time' => Carbon::now(),
        ]);

        $noShowBooking = $this->bookingService->markAsNoShow($booking->id);

        $this->assertEquals('no_show', $noShowBooking->status);
        $this->assertStringContainsString('no show', strtolower($noShowBooking->internal_notes));

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'no_show',
        ]);
    }

    /** @test */
    public function it_calculates_booking_price_correctly()
    {
        $service = Service::factory()->create([
            'price' => 400,
            'pricing_tiers' => [
                'junior_stylist' => 320,
                'senior_stylist' => 400,
                'master_stylist' => 480,
            ],
        ]);

        $staff = User::factory()->staff()->create([
            'profile' => ['tier' => 'master_stylist'],
        ]);

        $bookingData = [
            'service_id' => $service->id,
            'user_id' => $staff->id,
        ];

        $pricing = $this->bookingService->calculateBookingPrice($bookingData);

        $this->assertEquals(480, $pricing['base_price']);
        $this->assertEquals(25, $pricing['tax_rate']);
        $this->assertEquals(120, $pricing['tax_amount']);
        $this->assertEquals(600, $pricing['total_price']);
    }

    /** @test */
    public function it_can_find_available_slots_for_service()
    {
        $service = Service::factory()->create(['duration' => 60]);
        $staff = User::factory()->staff()->create();
        $location = Location::factory()->create();

        $date = Carbon::now()->addDay()->format('Y-m-d');
        $mockSlots = [
            ['start' => '09:00', 'end' => '10:00'],
            ['start' => '10:00', 'end' => '11:00'],
            ['start' => '14:00', 'end' => '15:00'],
        ];

        // Mock availability engine
        $this->availabilityEngine
            ->shouldReceive('getAvailableSlots')
            ->with($staff->id, $date, $service->duration, $location->id)
            ->once()
            ->andReturn($mockSlots);

        $availableSlots = $this->bookingService->getAvailableSlots(
            $service->id,
            $staff->id,
            $date,
            $location->id
        );

        $this->assertCount(3, $availableSlots);
        $this->assertEquals('09:00', $availableSlots[0]['start']);
        $this->assertEquals('15:00', $availableSlots[2]['end']);
    }

    /** @test */
    public function it_sends_automatic_reminders()
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_time' => Carbon::now()->addDay(),
            'reminder_sent' => false,
        ]);

        // Mock email service
        $this->emailService
            ->shouldReceive('sendBookingReminder')
            ->once()
            ->andReturn(true);

        $result = $this->bookingService->sendReminder($booking->id);

        $this->assertTrue($result);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'reminder_sent' => true,
        ]);
    }

    /** @test */
    public function it_handles_booking_conflicts_correctly()
    {
        $existingBooking = Booking::factory()->confirmed()->create([
            'start_time' => Carbon::now()->addDay()->setHour(10),
            'end_time' => Carbon::now()->addDay()->setHour(11),
        ]);

        $conflictingData = [
            'customer_id' => Customer::factory()->create()->id,
            'service_id' => Service::factory()->create()->id,
            'user_id' => $existingBooking->user_id, // Same staff
            'location_id' => $existingBooking->location_id, // Same location
            'start_time' => Carbon::now()->addDay()->setHour(10)->setMinute(30), // Overlapping
            'end_time' => Carbon::now()->addDay()->setHour(11)->setMinute(30),
        ];

        // Mock availability check to detect conflict
        $this->availabilityEngine
            ->shouldReceive('isSlotAvailable')
            ->once()
            ->andReturn(false);

        $this->expectException(BookingConflictException::class);

        $this->bookingService->createBooking($conflictingData);
    }

    /** @test */
    public function it_validates_business_hours()
    {
        $location = Location::factory()->create([
            'business_hours' => [
                'monday' => ['09:00', '17:00'],
                'sunday' => ['closed', 'closed'],
            ],
        ]);

        // Test booking outside business hours
        $sundayBooking = [
            'customer_id' => Customer::factory()->create()->id,
            'service_id' => Service::factory()->create()->id,
            'user_id' => User::factory()->staff()->create()->id,
            'location_id' => $location->id,
            'start_time' => Carbon::now()->next(Carbon::SUNDAY)->setHour(10),
            'end_time' => Carbon::now()->next(Carbon::SUNDAY)->setHour(11),
        ];

        $this->expectException(BookingValidationException::class);
        $this->expectExceptionMessage('outside business hours');

        $this->bookingService->createBooking($sundayBooking);
    }

    /** @test */
    public function it_generates_unique_booking_numbers()
    {
        $bookings = Booking::factory()->count(3)->create();

        $bookingNumbers = $bookings->pluck('booking_number')->toArray();

        $this->assertCount(3, array_unique($bookingNumbers));

        foreach ($bookingNumbers as $number) {
            $this->assertMatchesRegularExpression('/^BK\d{4}\d{5}$/', $number);
        }
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}