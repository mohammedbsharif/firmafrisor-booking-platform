<?php

namespace Tests\Unit\Services\Availability;

use Tests\TestCase;
use App\Services\Availability\AvailabilityEngine;
use App\Services\Availability\SlotGenerator;
use App\Services\Availability\TimezoneHandler;
use App\Services\Availability\CapacityManager;
use App\Services\Availability\ScheduleCalculator;
use App\Services\Availability\AvailabilityCache;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use App\Models\Tenant\Booking;
use App\Models\Tenant\BlackoutDate;
use App\Models\Tenant\AvailabilityRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;
use Mockery;

class AvailabilityEngineTest extends TestCase
{
    use RefreshDatabase;

    protected AvailabilityEngine $availabilityEngine;
    protected $slotGenerator;
    protected $timezoneHandler;
    protected $capacityManager;
    protected $scheduleCalculator;
    protected $cache;
    protected $tenant;
    protected $service;
    protected $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();

        // Mock dependencies
        $this->slotGenerator = Mockery::mock(SlotGenerator::class);
        $this->timezoneHandler = Mockery::mock(TimezoneHandler::class);
        $this->capacityManager = Mockery::mock(CapacityManager::class);
        $this->scheduleCalculator = Mockery::mock(ScheduleCalculator::class);
        $this->cache = Mockery::mock(AvailabilityCache::class);

        $this->availabilityEngine = new AvailabilityEngine(
            $this->slotGenerator,
            $this->timezoneHandler,
            $this->capacityManager,
            $this->scheduleCalculator,
            $this->cache
        );

        // Create test data
        $this->service = Service::factory()->create([
            'duration_minutes' => 60,
            'is_active' => true,
            'online_booking_enabled' => true,
        ]);

        $this->location = Location::factory()->create([
            'is_active' => true,
            'capacity' => 3,
        ]);
    }

    /** @test */
    public function it_can_get_available_slots_successfully()
    {
        $startDate = now()->addDays(1)->startOfDay();
        $endDate = now()->addDays(1)->endOfDay();
        $mockSlots = [
            [
                'start_time' => '09:00',
                'end_time' => '10:00',
                'start_datetime' => $startDate->copy()->setTime(9, 0)->toISOString(),
                'end_datetime' => $startDate->copy()->setTime(10, 0)->toISOString(),
                'available' => true,
            ],
            [
                'start_time' => '10:00',
                'end_time' => '11:00',
                'start_datetime' => $startDate->copy()->setTime(10, 0)->toISOString(),
                'end_datetime' => $startDate->copy()->setTime(11, 0)->toISOString(),
                'available' => true,
            ],
        ];

        // Mock cache miss
        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->with('test-cache-key')
            ->andReturn(null);

        // Mock operating hours
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->with($this->location, Mockery::type(Carbon::class))
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock slot generation
        $this->slotGenerator
            ->shouldReceive('generateDaySlots')
            ->once()
            ->andReturn($mockSlots);

        // Mock availability checks
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->times(4) // 2 slots × 2 times each
            ->andReturnUsing(function ($time) {
                return $time;
            });

        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->times(2) // Once for each slot
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->times(2)
            ->andReturn(true);

        // Mock cache put
        $this->cache
            ->shouldReceive('put')
            ->once()
            ->with('test-cache-key', $mockSlots, AvailabilityEngine::CACHE_TTL_MINUTES);

        $result = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );

        $this->assertCount(2, $result);
        $this->assertEquals('09:00', $result[0]['start_time']);
        $this->assertEquals('10:00', $result[1]['start_time']);
    }

    /** @test */
    public function it_returns_cached_results_when_available()
    {
        $startDate = now()->addDays(1)->startOfDay();
        $endDate = now()->addDays(1)->endOfDay();
        $cachedSlots = [
            ['start_time' => '09:00', 'end_time' => '10:00', 'available' => true]
        ];

        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->with('test-cache-key')
            ->andReturn($cachedSlots);

        $result = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );

        $this->assertEquals($cachedSlots, $result);
    }

    /** @test */
    public function it_validates_input_parameters()
    {
        $startDate = now()->addDays(2);
        $endDate = now()->addDays(1); // End before start

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Start date must be before end date');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_validates_date_range_not_too_large()
    {
        $startDate = now()->addDays(1);
        $endDate = now()->addDays(65); // More than MAX_ADVANCE_DAYS

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Date range cannot exceed 60 days');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_validates_start_date_not_in_past()
    {
        $startDate = now()->subDays(1); // Past date
        $endDate = now()->addDays(1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Start date cannot be in the past');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_validates_service_is_active()
    {
        $this->service->update(['is_active' => false]);

        $startDate = now()->addDays(1);
        $endDate = now()->addDays(2);

        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Service is not active');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_validates_location_is_active()
    {
        $this->location->update(['is_active' => false]);

        $startDate = now()->addDays(1);
        $endDate = now()->addDays(2);

        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Location is not active');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_validates_online_booking_is_enabled()
    {
        $this->service->update(['online_booking_enabled' => false]);

        $startDate = now()->addDays(1);
        $endDate = now()->addDays(2);

        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Online booking is not enabled for this service');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_validates_minimum_advance_hours()
    {
        $startDate = now()->addHour(); // Less than MIN_ADVANCE_HOURS (2)
        $endDate = now()->addDays(1);

        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Bookings must be made at least 2 hours in advance');

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_can_check_if_specific_slot_is_available()
    {
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->with($this->location, $startTime)
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock capacity check
        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->once()
            ->with($this->location, $startTime, $endTime, null, null)
            ->andReturn(true);

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $this->assertTrue($result);
    }

    /** @test */
    public function it_returns_false_for_slot_outside_business_hours()
    {
        $startTime = now()->addDays(1)->setTime(8, 0); // Before opening
        $endTime = $startTime->copy()->addHour();

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check (location closed)
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->with($this->location, $startTime)
            ->andReturn(null); // Closed

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $this->assertFalse($result);
    }

    /** @test */
    public function it_returns_false_for_slot_with_blackout_conflict()
    {
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Create blackout date
        BlackoutDate::factory()->create([
            'location_id' => $this->location->id,
            'start_date' => $startTime->toDateString(),
            'end_date' => $startTime->toDateString(),
            'is_active' => true,
        ]);

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $this->assertFalse($result);
    }

    /** @test */
    public function it_returns_false_for_slot_without_capacity()
    {
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock capacity check (no capacity)
        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->once()
            ->andReturn(false);

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $this->assertFalse($result);
    }

    /** @test */
    public function it_returns_false_for_slot_with_booking_conflict()
    {
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Create conflicting booking
        Booking::factory()->create([
            'location_id' => $this->location->id,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'status' => Booking::STATUS_CONFIRMED,
        ]);

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock capacity check
        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->once()
            ->andReturn(true);

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $this->assertFalse($result);
    }

    /** @test */
    public function it_can_get_availability_summary_for_date_range()
    {
        $startDate = now()->addDays(1);
        $endDate = now()->addDays(3);

        // Mock cache for each day
        $this->cache
            ->shouldReceive('generateKey')
            ->times(3) // 3 days
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->times(3)
            ->andReturn([
                ['start_time' => '09:00', 'end_time' => '10:00'],
                ['start_time' => '10:00', 'end_time' => '11:00'],
            ]);

        $summary = $this->availabilityEngine->getAvailabilitySummary(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );

        $this->assertCount(3, $summary);

        foreach ($summary as $daySummary) {
            $this->assertArrayHasKey('date', $daySummary);
            $this->assertArrayHasKey('day_name', $daySummary);
            $this->assertArrayHasKey('slots_available', $daySummary);
            $this->assertArrayHasKey('first_slot', $daySummary);
            $this->assertArrayHasKey('last_slot', $daySummary);
            $this->assertArrayHasKey('is_weekend', $daySummary);
            $this->assertArrayHasKey('is_holiday', $daySummary);
            $this->assertEquals(2, $daySummary['slots_available']);
            $this->assertEquals('09:00', $daySummary['first_slot']);
            $this->assertEquals('10:00', $daySummary['last_slot']);
        }
    }

    /** @test */
    public function it_can_get_next_available_slot()
    {
        $afterTime = now()->addDays(1)->setTime(10, 0);
        $mockSlots = [
            [
                'start_time' => '14:00',
                'end_time' => '15:00',
                'start_datetime' => $afterTime->copy()->setTime(14, 0)->toISOString(),
                'end_datetime' => $afterTime->copy()->setTime(15, 0)->toISOString(),
                'available' => true,
            ]
        ];

        // Mock cache
        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        // Mock operating hours
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock slot generation
        $this->slotGenerator
            ->shouldReceive('generateDaySlots')
            ->once()
            ->andReturn($mockSlots);

        // Mock availability check
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->once()
            ->andReturn(true);

        // Mock cache put
        $this->cache
            ->shouldReceive('put')
            ->once();

        $nextSlot = $this->availabilityEngine->getNextAvailableSlot(
            $this->service->id,
            $this->location->id,
            $afterTime
        );

        $this->assertNotNull($nextSlot);
        $this->assertEquals('14:00', $nextSlot['start_time']);
    }

    /** @test */
    public function it_returns_null_when_no_next_slot_available()
    {
        $afterTime = now()->addDays(1)->setTime(10, 0);

        // Mock cache
        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        // Mock operating hours (closed)
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(null);

        // Mock cache put
        $this->cache
            ->shouldReceive('put')
            ->once();

        $nextSlot = $this->availabilityEngine->getNextAvailableSlot(
            $this->service->id,
            $this->location->id,
            $afterTime
        );

        $this->assertNull($nextSlot);
    }

    /** @test */
    public function it_can_invalidate_cache()
    {
        $this->cache
            ->shouldReceive('invalidate')
            ->once()
            ->with($this->service->id, $this->location->id, null);

        $this->availabilityEngine->invalidateCache($this->service->id, $this->location->id);

        // Assert method executed without error
        $this->assertTrue(true);
    }

    /** @test */
    public function it_excludes_booking_when_checking_availability()
    {
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();
        $excludeBookingId = 123;

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock capacity check with exclude booking ID
        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->once()
            ->with($this->location, $startTime, $endTime, null, $excludeBookingId)
            ->andReturn(true);

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime,
            null,
            $excludeBookingId
        );

        $this->assertTrue($result);
    }

    /** @test */
    public function it_handles_staff_specific_availability()
    {
        $staffId = 456;
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Mock timezone conversion
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->twice()
            ->andReturnUsing(function ($time) {
                return $time;
            });

        // Mock business hours check
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once()
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock capacity check with staff ID
        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->once()
            ->with($this->location, $startTime, $endTime, $staffId, null)
            ->andReturn(true);

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime,
            $staffId
        );

        $this->assertTrue($result);
    }

    /** @test */
    public function it_handles_exceptions_gracefully_during_slot_availability_check()
    {
        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Mock timezone conversion to throw exception
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->once()
            ->andThrow(new \Exception('Timezone conversion failed'));

        $result = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $this->assertFalse($result);
    }

    /** @test */
    public function it_respects_slot_limit_option()
    {
        $startDate = now()->addDays(1)->startOfDay();
        $endDate = now()->addDays(2)->endOfDay();
        $limit = 3;

        $mockSlots = array_fill(0, 10, [ // Generate 10 slots
            'start_time' => '09:00',
            'end_time' => '10:00',
            'start_datetime' => $startDate->copy()->setTime(9, 0)->toISOString(),
            'end_datetime' => $startDate->copy()->setTime(10, 0)->toISOString(),
            'available' => true,
        ]);

        // Mock cache miss
        $this->cache
            ->shouldReceive('generateKey')
            ->once()
            ->andReturn('test-cache-key');

        $this->cache
            ->shouldReceive('get')
            ->once()
            ->andReturn(null);

        // Mock operating hours for each day
        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->once() // Only first day should be processed due to limit
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        // Mock slot generation
        $this->slotGenerator
            ->shouldReceive('generateDaySlots')
            ->once()
            ->andReturn(array_slice($mockSlots, 0, 5)); // Return 5 slots for first day

        // Mock availability checks for first 3 slots only (due to limit)
        $this->timezoneHandler
            ->shouldReceive('toLocal')
            ->times(6) // 3 slots × 2 times each
            ->andReturnUsing(function ($time) {
                return $time;
            });

        $this->scheduleCalculator
            ->shouldReceive('getOperatingHours')
            ->times(3)
            ->andReturn(['start' => '09:00', 'end' => '17:00']);

        $this->capacityManager
            ->shouldReceive('hasAvailableCapacity')
            ->times(3)
            ->andReturn(true);

        // Mock cache put
        $this->cache
            ->shouldReceive('put')
            ->once()
            ->with('test-cache-key', Mockery::on(function ($slots) {
                return count($slots) === 3; // Should be limited to 3
            }), AvailabilityEngine::CACHE_TTL_MINUTES);

        $result = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate,
            null,
            ['limit' => $limit]
        );

        $this->assertCount($limit, $result);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}