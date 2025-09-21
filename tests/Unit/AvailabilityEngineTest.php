<?php

namespace Tests\Unit;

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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;

class AvailabilityEngineTest extends TestCase
{
    use RefreshDatabase;

    protected AvailabilityEngine $availabilityEngine;
    protected SlotGenerator $slotGenerator;
    protected TimezoneHandler $timezoneHandler;
    protected CapacityManager $capacityManager;
    protected ScheduleCalculator $scheduleCalculator;
    protected AvailabilityCache $availabilityCache;

    protected function setUp(): void
    {
        parent::setUp();

        // Mock dependencies
        $this->timezoneHandler = Mockery::mock(TimezoneHandler::class);
        $this->slotGenerator = Mockery::mock(SlotGenerator::class);
        $this->capacityManager = Mockery::mock(CapacityManager::class);
        $this->scheduleCalculator = Mockery::mock(ScheduleCalculator::class);
        $this->availabilityCache = Mockery::mock(AvailabilityCache::class);

        // Create availability engine instance
        $this->availabilityEngine = new AvailabilityEngine(
            $this->slotGenerator,
            $this->timezoneHandler,
            $this->capacityManager,
            $this->scheduleCalculator,
            $this->availabilityCache
        );

        // Set up timezone handler defaults
        $this->timezoneHandler
            ->shouldReceive('now')
            ->andReturn(Carbon::parse('2024-01-15 10:00:00'))
            ->byDefault();

        $this->timezoneHandler
            ->shouldReceive('getTimezone')
            ->andReturn('Europe/Copenhagen')
            ->byDefault();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** @test */
    public function it_can_generate_available_slots_for_a_service()
    {
        // Arrange
        $service = Service::factory()->create([
            'duration_minutes' => 60,
            'buffer_time_minutes' => 15,
            'is_active' => true,
            'online_booking_enabled' => true
        ]);

        $location = Location::factory()->create([
            'is_active' => true,
            'capacity' => 2
        ]);

        $startDate = Carbon::parse('2024-01-16');
        $endDate = Carbon::parse('2024-01-16');

        // Mock cache miss
        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_123');

        $this->availabilityCache
            ->shouldReceive('get')
            ->with('cache_key_123')
            ->andReturn(null);

        // Mock slot generation
        $mockSlots = [
            [
                'start_time' => '09:00',
                'end_time' => '10:00',
                'start_datetime' => '2024-01-16T09:00:00Z',
                'end_datetime' => '2024-01-16T10:00:00Z',
                'duration_minutes' => 60
            ],
            [
                'start_time' => '10:15',
                'end_time' => '11:15',
                'start_datetime' => '2024-01-16T10:15:00Z',
                'end_datetime' => '2024-01-16T11:15:00Z',
                'duration_minutes' => 60
            ]
        ];

        $this->slotGenerator
            ->shouldReceive('generateSlots')
            ->andReturn($mockSlots);

        // Mock availability cache put
        $this->availabilityCache
            ->shouldReceive('put')
            ->andReturn(true);

        // Act
        $result = $this->availabilityEngine->generateAvailableSlots(
            $service->id,
            $location->id,
            $startDate,
            $endDate
        );

        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('slots', $result);
        $this->assertArrayHasKey('metadata', $result);
        $this->assertCount(2, $result['slots']);
    }

    /** @test */
    public function it_returns_cached_results_when_available()
    {
        // Arrange
        $service = Service::factory()->create();
        $location = Location::factory()->create();
        $startDate = Carbon::parse('2024-01-16');
        $endDate = Carbon::parse('2024-01-16');

        $cachedResult = [
            'slots' => [
                [
                    'start_time' => '09:00',
                    'end_time' => '10:00',
                    'start_datetime' => '2024-01-16T09:00:00Z',
                    'end_datetime' => '2024-01-16T10:00:00Z'
                ]
            ],
            'metadata' => [
                'execution_time_ms' => 50,
                'cache_hit' => true
            ]
        ];

        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_123');

        $this->availabilityCache
            ->shouldReceive('get')
            ->with('cache_key_123')
            ->andReturn($cachedResult);

        // Act
        $result = $this->availabilityEngine->generateAvailableSlots(
            $service->id,
            $location->id,
            $startDate,
            $endDate
        );

        // Assert
        $this->assertEquals($cachedResult, $result);
    }

    /** @test */
    public function it_validates_input_parameters()
    {
        // Arrange
        $serviceId = 1;
        $locationId = 1;
        $startDate = Carbon::parse('2024-01-16');
        $endDate = Carbon::parse('2024-01-15'); // End before start

        // Act & Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Start date must be before end date');

        $this->availabilityEngine->generateAvailableSlots(
            $serviceId,
            $locationId,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_applies_business_rule_constraints()
    {
        // Arrange
        $service = Service::factory()->create([
            'advance_booking_hours' => 24, // 24 hours minimum advance
            'is_active' => true,
            'online_booking_enabled' => true
        ]);

        $location = Location::factory()->create(['is_active' => true]);

        // Try to book for tomorrow (less than 24 hours advance)
        $startDate = Carbon::parse('2024-01-16 08:00:00'); // Current time is 10:00, so this is less than 24h
        $endDate = Carbon::parse('2024-01-16 18:00:00');

        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_123');

        $this->availabilityCache
            ->shouldReceive('get')
            ->andReturn(null);

        $this->availabilityCache
            ->shouldReceive('put')
            ->andReturn(true);

        // Act
        $result = $this->availabilityEngine->generateAvailableSlots(
            $service->id,
            $location->id,
            $startDate,
            $endDate
        );

        // Assert
        $this->assertEmpty($result['slots']);
    }

    /** @test */
    public function it_checks_specific_slot_availability()
    {
        // Arrange
        $service = Service::factory()->create([
            'is_active' => true,
            'online_booking_enabled' => true
        ]);

        $location = Location::factory()->create(['is_active' => true]);

        $startTime = Carbon::parse('2024-01-16 14:00:00');
        $endTime = Carbon::parse('2024-01-16 15:00:00');

        // Mock schedule calculator
        $this->scheduleCalculator
            ->shouldReceive('isTimeWithinOperatingHours')
            ->with($location, $startTime, $endTime)
            ->andReturn(true);

        // Mock capacity manager
        $this->capacityManager
            ->shouldReceive('isCapacityAvailable')
            ->with($location, $startTime, $endTime, null)
            ->andReturn(true);

        // Act
        $result = $this->availabilityEngine->isSlotAvailable(
            $service->id,
            $location->id,
            $startTime,
            $endTime
        );

        // Assert
        $this->assertTrue($result);
    }

    /** @test */
    public function it_returns_false_for_unavailable_slots()
    {
        // Arrange
        $service = Service::factory()->create([
            'is_active' => true,
            'online_booking_enabled' => true
        ]);

        $location = Location::factory()->create(['is_active' => true]);

        $startTime = Carbon::parse('2024-01-16 14:00:00');
        $endTime = Carbon::parse('2024-01-16 15:00:00');

        // Mock schedule calculator - outside operating hours
        $this->scheduleCalculator
            ->shouldReceive('isTimeWithinOperatingHours')
            ->with($location, $startTime, $endTime)
            ->andReturn(false);

        // Act
        $result = $this->availabilityEngine->isSlotAvailable(
            $service->id,
            $location->id,
            $startTime,
            $endTime
        );

        // Assert
        $this->assertFalse($result);
    }

    /** @test */
    public function it_finds_next_available_slot()
    {
        // Arrange
        $service = Service::factory()->create();
        $location = Location::factory()->create();

        $expectedSlot = [
            'start_time' => '14:00',
            'end_time' => '15:00',
            'start_datetime' => '2024-01-16T14:00:00Z',
            'end_datetime' => '2024-01-16T15:00:00Z'
        ];

        // Mock cache operations
        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_123');

        $this->availabilityCache
            ->shouldReceive('get')
            ->andReturn(null);

        $this->availabilityCache
            ->shouldReceive('put')
            ->andReturn(true);

        $this->slotGenerator
            ->shouldReceive('generateSlots')
            ->andReturn([$expectedSlot]);

        // Act
        $result = $this->availabilityEngine->getNextAvailableSlot(
            $service->id,
            $location->id
        );

        // Assert
        $this->assertEquals($expectedSlot, $result);
    }

    /** @test */
    public function it_generates_availability_summary()
    {
        // Arrange
        $service = Service::factory()->create();
        $location = Location::factory()->create();
        $startDate = Carbon::parse('2024-01-16');
        $endDate = Carbon::parse('2024-01-17');

        // Mock cache operations for each day
        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_day1', 'cache_key_day2');

        $this->availabilityCache
            ->shouldReceive('get')
            ->andReturn(null);

        $this->availabilityCache
            ->shouldReceive('put')
            ->andReturn(true);

        $this->slotGenerator
            ->shouldReceive('generateSlots')
            ->andReturn([
                [
                    'start_time' => '09:00',
                    'end_time' => '10:00',
                    'start_datetime' => '2024-01-16T09:00:00Z',
                    'end_datetime' => '2024-01-16T10:00:00Z'
                ]
            ], [
                [
                    'start_time' => '14:00',
                    'end_time' => '15:00',
                    'start_datetime' => '2024-01-17T14:00:00Z',
                    'end_datetime' => '2024-01-17T15:00:00Z'
                ]
            ]);

        // Act
        $result = $this->availabilityEngine->getAvailabilitySummary(
            $service->id,
            $location->id,
            $startDate,
            $endDate
        );

        // Assert
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertArrayHasKey('2024-01-16', $result);
        $this->assertArrayHasKey('2024-01-17', $result);

        $firstDay = $result['2024-01-16'];
        $this->assertEquals('2024-01-16', $firstDay['date']);
        $this->assertEquals('Tuesday', $firstDay['day_name']);
        $this->assertEquals(1, $firstDay['available_slots']);
        $this->assertEquals('09:00', $firstDay['first_available']);
    }

    /** @test */
    public function it_handles_exceptions_gracefully()
    {
        // Arrange
        $service = Service::factory()->create();
        $location = Location::factory()->create();
        $startDate = Carbon::parse('2024-01-16');
        $endDate = Carbon::parse('2024-01-16');

        // Mock cache to throw exception
        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_123');

        $this->availabilityCache
            ->shouldReceive('get')
            ->andThrow(new \Exception('Cache error'));

        // Act & Assert
        $this->expectException(\Exception::class);

        $this->availabilityEngine->generateAvailableSlots(
            $service->id,
            $location->id,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_clears_location_cache()
    {
        // Arrange
        $locationId = 123;

        $this->availabilityCache
            ->shouldReceive('clearLocationCache')
            ->with($locationId)
            ->once();

        // Act
        $this->availabilityEngine->clearLocationCache($locationId);

        // Assert - Mockery will verify the expectation
    }

    /** @test */
    public function it_clears_service_cache()
    {
        // Arrange
        $serviceId = 456;

        $this->availabilityCache
            ->shouldReceive('clearServiceCache')
            ->with($serviceId)
            ->once();

        // Act
        $this->availabilityEngine->clearServiceCache($serviceId);

        // Assert - Mockery will verify the expectation
    }

    /** @test */
    public function it_returns_cache_statistics()
    {
        // Arrange
        $expectedStats = [
            'hits' => 150,
            'misses' => 25,
            'hit_rate' => 85.7,
            'cache_size' => '2.5MB'
        ];

        $this->availabilityCache
            ->shouldReceive('getStats')
            ->andReturn($expectedStats);

        // Act
        $result = $this->availabilityEngine->getCacheStats();

        // Assert
        $this->assertEquals($expectedStats, $result);
    }

    /** @test */
    public function it_handles_date_range_too_large()
    {
        // Arrange
        $serviceId = 1;
        $locationId = 1;
        $startDate = Carbon::parse('2024-01-16');
        $endDate = Carbon::parse('2024-12-31'); // More than 60 days

        // Act & Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Date range too large');

        $this->availabilityEngine->generateAvailableSlots(
            $serviceId,
            $locationId,
            $startDate,
            $endDate
        );
    }

    /** @test */
    public function it_respects_service_advance_booking_hours()
    {
        // Arrange
        $service = Service::factory()->create([
            'advance_booking_hours' => 48, // 48 hours advance required
            'is_active' => true,
            'online_booking_enabled' => true
        ]);

        $location = Location::factory()->create(['is_active' => true]);

        // Try to book for tomorrow (only 24 hours advance, but service requires 48)
        $tomorrow = Carbon::parse('2024-01-16 10:00:00'); // Same time tomorrow
        $startDate = $tomorrow;
        $endDate = $tomorrow->copy()->addHours(8);

        $this->availabilityCache
            ->shouldReceive('generateCacheKey')
            ->andReturn('cache_key_123');

        $this->availabilityCache
            ->shouldReceive('get')
            ->andReturn(null);

        $this->availabilityCache
            ->shouldReceive('put')
            ->andReturn(true);

        // Act
        $result = $this->availabilityEngine->generateAvailableSlots(
            $service->id,
            $location->id,
            $startDate,
            $endDate
        );

        // Assert
        $this->assertEmpty($result['slots']);
    }
}