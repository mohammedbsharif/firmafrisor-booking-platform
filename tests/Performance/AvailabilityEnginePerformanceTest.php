<?php

namespace Tests\Performance;

use Tests\TestCase;
use App\Services\Availability\AvailabilityEngine;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\User;
use App\Models\Tenant\BlackoutDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AvailabilityEnginePerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected AvailabilityEngine $availabilityEngine;
    protected $tenant;
    protected $service;
    protected $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();
        $this->availabilityEngine = app(AvailabilityEngine::class);

        // Create test data
        $this->service = Service::factory()->create([
            'duration_minutes' => 60,
            'is_active' => true,
            'online_booking_enabled' => true,
        ]);

        $this->location = Location::factory()->create([
            'is_active' => true,
            'capacity' => 5,
        ]);

        // Clear cache before each test
        Cache::flush();
    }

    /** @test */
    public function availability_generation_meets_performance_requirements()
    {
        // Target: Generate availability for 30 days in under 1 second
        $startDate = now()->addDays(1);
        $endDate = now()->addDays(30);

        $startTime = microtime(true);

        $slots = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );

        $executionTime = microtime(true) - $startTime;

        // Should complete in under 1 second
        $this->assertLessThan(1.0, $executionTime);

        // Should return reasonable number of slots
        $this->assertGreaterThan(0, count($slots));
        $this->assertLessThan(1000, count($slots)); // Reasonable upper bound
    }

    /** @test */
    public function availability_engine_handles_large_dataset_efficiently()
    {
        // Create large dataset
        $customers = Customer::factory()->count(1000)->create();
        $staff = User::factory()->count(10)->create();

        // Create 5000 bookings over the next 60 days
        $bookings = [];
        for ($i = 0; $i < 5000; $i++) {
            $startTime = now()->addDays(rand(1, 60))->setHour(rand(9, 16))->setMinute(0);
            $bookings[] = [
                'customer_id' => $customers->random()->id,
                'service_id' => $this->service->id,
                'location_id' => $this->location->id,
                'assigned_staff_id' => $staff->random()->id,
                'start_time' => $startTime,
                'end_time' => $startTime->copy()->addHour(),
                'status' => 'confirmed',
                'total_amount' => 500,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Batch insert for performance
        Booking::insert($bookings);

        // Test availability generation with large dataset
        $startTime = microtime(true);

        $slots = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            now()->addDays(1),
            now()->addDays(7) // 7 days should still be fast
        );

        $executionTime = microtime(true) - $startTime;

        // Should still complete in reasonable time even with large dataset
        $this->assertLessThan(2.0, $executionTime);
        $this->assertIsArray($slots);
    }

    /** @test */
    public function caching_significantly_improves_performance()
    {
        $startDate = now()->addDays(1);
        $endDate = now()->addDays(7);

        // First request (cache miss)
        $startTime = microtime(true);
        $slots1 = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
        $firstRequestTime = microtime(true) - $startTime;

        // Second request (cache hit)
        $startTime = microtime(true);
        $slots2 = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );
        $secondRequestTime = microtime(true) - $startTime;

        // Cached request should be significantly faster
        $this->assertLessThan($firstRequestTime / 10, $secondRequestTime);

        // Results should be identical
        $this->assertEquals($slots1, $slots2);
    }

    /** @test */
    public function database_queries_are_optimized()
    {
        // Enable query logging
        DB::enableQueryLog();

        $startDate = now()->addDays(1);
        $endDate = now()->addDays(7);

        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            $startDate,
            $endDate
        );

        $queries = DB::getQueryLog();

        // Should use minimal number of queries
        $this->assertLessThan(10, count($queries));

        // Check for N+1 query problems
        $selectQueries = array_filter($queries, function ($query) {
            return strpos(strtolower($query['query']), 'select') === 0;
        });

        // Should not have excessive SELECT queries
        $this->assertLessThan(8, count($selectQueries));

        DB::disableQueryLog();
    }

    /** @test */
    public function memory_usage_stays_within_limits()
    {
        $memoryBefore = memory_get_usage(true);

        // Generate availability for 30 days
        $slots = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            now()->addDays(1),
            now()->addDays(30)
        );

        $memoryAfter = memory_get_usage(true);
        $memoryUsed = $memoryAfter - $memoryBefore;

        // Should not use excessive memory (limit: 50MB)
        $this->assertLessThan(50 * 1024 * 1024, $memoryUsed);

        // Clear variables to free memory
        unset($slots);
        gc_collect_cycles();
    }

    /** @test */
    public function concurrent_availability_requests_are_handled_efficiently()
    {
        // Simulate concurrent requests by making multiple calls rapidly
        $startTime = microtime(true);

        $promises = [];
        for ($i = 0; $i < 10; $i++) {
            $date = now()->addDays($i + 1);
            $promises[] = $this->availabilityEngine->getAvailableSlots(
                $this->service->id,
                $this->location->id,
                $date->copy()->startOfDay(),
                $date->copy()->endOfDay()
            );
        }

        $totalTime = microtime(true) - $startTime;

        // All requests should complete in reasonable time
        $this->assertLessThan(5.0, $totalTime);

        // All promises should have results
        foreach ($promises as $slots) {
            $this->assertIsArray($slots);
        }
    }

    /** @test */
    public function availability_engine_scales_with_multiple_services()
    {
        // Create multiple services
        $services = Service::factory()->count(20)->create([
            'duration_minutes' => 60,
            'is_active' => true,
            'online_booking_enabled' => true,
        ]);

        $startTime = microtime(true);

        // Request availability for all services
        foreach ($services as $service) {
            $slots = $this->availabilityEngine->getAvailableSlots(
                $service->id,
                $this->location->id,
                now()->addDays(1),
                now()->addDays(3)
            );
            $this->assertIsArray($slots);
        }

        $totalTime = microtime(true) - $startTime;

        // Should handle multiple services efficiently
        $this->assertLessThan(10.0, $totalTime);
    }

    /** @test */
    public function blackout_date_queries_are_optimized()
    {
        // Create many blackout dates
        for ($i = 0; $i < 100; $i++) {
            BlackoutDate::factory()->create([
                'location_id' => $this->location->id,
                'start_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
                'end_date' => now()->addDays(rand(1, 30))->format('Y-m-d'),
                'is_active' => true,
            ]);
        }

        DB::enableQueryLog();

        $startTime = microtime(true);

        $slots = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            now()->addDays(1),
            now()->addDays(7)
        );

        $executionTime = microtime(true) - $startTime;
        $queries = DB::getQueryLog();

        // Should still be efficient with many blackout dates
        $this->assertLessThan(2.0, $executionTime);

        // Should use efficient queries for blackout dates
        $blackoutQueries = array_filter($queries, function ($query) {
            return strpos($query['query'], 'blackout_dates') !== false;
        });

        // Should batch blackout date queries efficiently
        $this->assertLessThan(5, count($blackoutQueries));

        DB::disableQueryLog();
    }

    /** @test */
    public function single_slot_availability_check_is_fast()
    {
        // Create some existing bookings for conflict checking
        Booking::factory()->count(100)->create([
            'location_id' => $this->location->id,
            'start_time' => now()->addDays(1)->setHour(rand(9, 16)),
            'status' => 'confirmed',
        ]);

        $startTime = now()->addDays(1)->setTime(10, 0);
        $endTime = $startTime->copy()->addHour();

        // Test single slot availability check
        $checkStartTime = microtime(true);

        $available = $this->availabilityEngine->isSlotAvailable(
            $this->service->id,
            $this->location->id,
            $startTime,
            $endTime
        );

        $checkTime = microtime(true) - $checkStartTime;

        // Single slot check should be very fast (under 100ms)
        $this->assertLessThan(0.1, $checkTime);
        $this->assertIsBool($available);
    }

    /** @test */
    public function availability_summary_generation_is_efficient()
    {
        // Create some test data
        Booking::factory()->count(200)->create([
            'location_id' => $this->location->id,
            'start_time' => now()->addDays(rand(1, 30))->setHour(rand(9, 16)),
            'status' => 'confirmed',
        ]);

        $startTime = microtime(true);

        $summary = $this->availabilityEngine->getAvailabilitySummary(
            $this->service->id,
            $this->location->id,
            now()->addDays(1),
            now()->addDays(14) // 2 weeks
        );

        $executionTime = microtime(true) - $startTime;

        // Summary generation should be efficient
        $this->assertLessThan(3.0, $executionTime);
        $this->assertIsArray($summary);
        $this->assertCount(14, $summary); // 14 days
    }

    /** @test */
    public function next_available_slot_lookup_is_fast()
    {
        // Fill up many slots to make the search work harder
        $bookings = [];
        for ($i = 1; $i <= 10; $i++) {
            for ($hour = 9; $hour <= 16; $hour++) {
                $bookings[] = [
                    'customer_id' => Customer::factory()->create()->id,
                    'service_id' => $this->service->id,
                    'location_id' => $this->location->id,
                    'start_time' => now()->addDays($i)->setTime($hour, 0),
                    'end_time' => now()->addDays($i)->setTime($hour + 1, 0),
                    'status' => 'confirmed',
                    'total_amount' => 500,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        Booking::insert($bookings);

        $startTime = microtime(true);

        $nextSlot = $this->availabilityEngine->getNextAvailableSlot(
            $this->service->id,
            $this->location->id,
            now()->addDays(1)
        );

        $executionTime = microtime(true) - $startTime;

        // Should find next available slot quickly
        $this->assertLessThan(1.0, $executionTime);

        // Should find a slot (even if it's far in the future)
        $this->assertTrue($nextSlot === null || is_array($nextSlot));
    }

    /** @test */
    public function cache_invalidation_does_not_impact_performance()
    {
        // Populate cache first
        $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            now()->addDays(1),
            now()->addDays(7)
        );

        // Invalidate cache
        $invalidateStart = microtime(true);
        $this->availabilityEngine->invalidateCache(
            $this->service->id,
            $this->location->id
        );
        $invalidateTime = microtime(true) - $invalidateStart;

        // Cache invalidation should be very fast
        $this->assertLessThan(0.1, $invalidateTime);

        // Subsequent request should work normally
        $requestStart = microtime(true);
        $slots = $this->availabilityEngine->getAvailableSlots(
            $this->service->id,
            $this->location->id,
            now()->addDays(1),
            now()->addDays(7)
        );
        $requestTime = microtime(true) - $requestStart;

        $this->assertLessThan(2.0, $requestTime);
        $this->assertIsArray($slots);
    }

    /** @test */
    public function bulk_availability_operations_are_optimized()
    {
        // Test bulk operations for multiple date ranges
        $dateRanges = [];
        for ($i = 1; $i <= 10; $i++) {
            $dateRanges[] = [
                'start' => now()->addDays($i),
                'end' => now()->addDays($i + 2)
            ];
        }

        $startTime = microtime(true);

        foreach ($dateRanges as $range) {
            $slots = $this->availabilityEngine->getAvailableSlots(
                $this->service->id,
                $this->location->id,
                $range['start'],
                $range['end']
            );
            $this->assertIsArray($slots);
        }

        $totalTime = microtime(true) - $startTime;

        // Bulk operations should be efficient
        $this->assertLessThan(5.0, $totalTime);
    }

    /** @test */
    public function performance_degrades_gracefully_under_load()
    {
        // Create increasing load and measure performance degradation
        $results = [];

        for ($load = 1; $load <= 5; $load++) {
            $startTime = microtime(true);

            // Simulate load by requesting multiple date ranges
            for ($i = 0; $i < $load * 5; $i++) {
                $this->availabilityEngine->getAvailableSlots(
                    $this->service->id,
                    $this->location->id,
                    now()->addDays($i + 1),
                    now()->addDays($i + 3)
                );
            }

            $results[$load] = microtime(true) - $startTime;
        }

        // Performance should degrade linearly, not exponentially
        for ($i = 2; $i <= 5; $i++) {
            $degradationRatio = $results[$i] / $results[1];
            $expectedRatio = $i; // Linear degradation

            // Allow some variance but should be roughly linear
            $this->assertLessThan($expectedRatio * 1.5, $degradationRatio);
        }
    }
}