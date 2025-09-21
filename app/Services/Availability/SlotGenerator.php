<?php

namespace App\Services\Availability;

use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * High-performance slot generation algorithms
 *
 * Handles:
 * - Time slot generation based on service duration
 * - Buffer time calculations
 * - Break time handling
 * - Capacity-aware slot creation
 * - Multiple slot duration patterns
 */
class SlotGenerator
{
    protected TimezoneHandler $timezoneHandler;

    public function __construct(TimezoneHandler $timezoneHandler)
    {
        $this->timezoneHandler = $timezoneHandler;
    }

    /**
     * Generate time slots for a specific day
     */
    public function generateDaySlots(
        Service $service,
        Location $location,
        Carbon $date,
        array $operatingHours,
        ?int $staffId = null
    ): array {
        $slots = [];

        // Parse operating hours
        $dayStart = $date->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $date->copy()->setTimeFromTimeString($operatingHours['end']);

        // Apply minimum advance time if date is today
        if ($date->isToday()) {
            $minAdvanceTime = now()->addHours(config('booking.min_advance_hours', 2));
            if ($dayStart->lt($minAdvanceTime)) {
                $dayStart = $minAdvanceTime->copy();

                // Round up to next slot boundary
                $slotDuration = $this->getSlotDuration($service);
                $minutesToNext = $slotDuration - ($dayStart->minute % $slotDuration);
                if ($minutesToNext < $slotDuration) {
                    $dayStart->addMinutes($minutesToNext);
                }
            }
        }

        // Generate slots
        $currentTime = $dayStart->copy();
        $slotDuration = $this->getSlotDuration($service);
        $serviceDuration = $service->duration_minutes;
        $bufferTime = $service->buffer_time_minutes ?? 0;

        while ($currentTime->copy()->addMinutes($serviceDuration)->lte($dayEnd)) {
            $slotEnd = $currentTime->copy()->addMinutes($serviceDuration);

            // Create slot
            $slot = [
                'start_time' => $currentTime->format('H:i'),
                'end_time' => $slotEnd->format('H:i'),
                'start_datetime' => $this->timezoneHandler->toUtc($currentTime)->toISOString(),
                'end_datetime' => $this->timezoneHandler->toUtc($slotEnd)->toISOString(),
                'duration_minutes' => $serviceDuration,
                'capacity' => $location->capacity,
                'is_available' => true,
                'service_id' => $service->id,
                'location_id' => $location->id,
                'metadata' => [
                    'buffer_time' => $bufferTime,
                    'slot_duration' => $slotDuration,
                    'timezone' => config('app.timezone', 'Europe/Copenhagen')
                ]
            ];

            $slots[] = $slot;

            // Move to next slot (service duration + buffer time)
            $currentTime->addMinutes($serviceDuration + $bufferTime);
        }

        Log::debug('Generated day slots', [
            'date' => $date->toDateString(),
            'service_id' => $service->id,
            'location_id' => $location->id,
            'slots_count' => count($slots),
            'operating_hours' => $operatingHours
        ]);

        return $slots;
    }

    /**
     * Generate slots with custom patterns (e.g., different durations throughout the day)
     */
    public function generateSlotsWithPattern(
        Service $service,
        Location $location,
        Carbon $date,
        array $operatingHours,
        array $pattern
    ): array {
        $slots = [];
        $dayStart = $date->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $date->copy()->setTimeFromTimeString($operatingHours['end']);

        foreach ($pattern as $timeBlock) {
            $blockStart = $date->copy()->setTimeFromTimeString($timeBlock['start']);
            $blockEnd = $date->copy()->setTimeFromTimeString($timeBlock['end']);
            $blockSlotDuration = $timeBlock['slot_duration'] ?? $this->getSlotDuration($service);

            // Ensure block is within operating hours
            $blockStart = $blockStart->gt($dayStart) ? $blockStart : $dayStart;
            $blockEnd = $blockEnd->lt($dayEnd) ? $blockEnd : $dayEnd;

            if ($blockStart->gte($blockEnd)) {
                continue;
            }

            $blockSlots = $this->generateBlockSlots(
                $service,
                $location,
                $blockStart,
                $blockEnd,
                $blockSlotDuration,
                $timeBlock
            );

            $slots = array_merge($slots, $blockSlots);
        }

        return $slots;
    }

    /**
     * Generate express slots (shorter intervals for quick services)
     */
    public function generateExpressSlots(
        Service $service,
        Location $location,
        Carbon $date,
        array $operatingHours,
        int $expressSlotDuration = 15
    ): array {
        $slots = [];
        $dayStart = $date->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $date->copy()->setTimeFromTimeString($operatingHours['end']);

        $currentTime = $dayStart->copy();
        $serviceDuration = $service->duration_minutes;

        while ($currentTime->copy()->addMinutes($serviceDuration)->lte($dayEnd)) {
            $slotEnd = $currentTime->copy()->addMinutes($serviceDuration);

            $slot = [
                'start_time' => $currentTime->format('H:i'),
                'end_time' => $slotEnd->format('H:i'),
                'start_datetime' => $this->timezoneHandler->toUtc($currentTime)->toISOString(),
                'end_datetime' => $this->timezoneHandler->toUtc($slotEnd)->toISOString(),
                'duration_minutes' => $serviceDuration,
                'capacity' => $location->capacity,
                'is_available' => true,
                'is_express' => true,
                'service_id' => $service->id,
                'location_id' => $location->id
            ];

            $slots[] = $slot;
            $currentTime->addMinutes($expressSlotDuration);
        }

        return $slots;
    }

    /**
     * Generate slots with break periods
     */
    public function generateSlotsWithBreaks(
        Service $service,
        Location $location,
        Carbon $date,
        array $operatingHours,
        array $breaks = []
    ): array {
        $slots = [];
        $dayStart = $date->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $date->copy()->setTimeFromTimeString($operatingHours['end']);

        // Sort breaks by start time
        usort($breaks, function ($a, $b) {
            return strcmp($a['start'], $b['start']);
        });

        $currentTime = $dayStart->copy();
        $slotDuration = $this->getSlotDuration($service);
        $serviceDuration = $service->duration_minutes;

        foreach ($breaks as $break) {
            $breakStart = $date->copy()->setTimeFromTimeString($break['start']);
            $breakEnd = $date->copy()->setTimeFromTimeString($break['end']);

            // Generate slots before break
            while ($currentTime->copy()->addMinutes($serviceDuration)->lte($breakStart)) {
                $slotEnd = $currentTime->copy()->addMinutes($serviceDuration);

                $slot = [
                    'start_time' => $currentTime->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                    'start_datetime' => $this->timezoneHandler->toUtc($currentTime)->toISOString(),
                    'end_datetime' => $this->timezoneHandler->toUtc($slotEnd)->toISOString(),
                    'duration_minutes' => $serviceDuration,
                    'capacity' => $location->capacity,
                    'is_available' => true,
                    'service_id' => $service->id,
                    'location_id' => $location->id
                ];

                $slots[] = $slot;
                $currentTime->addMinutes($slotDuration);
            }

            // Skip to end of break
            $currentTime = $breakEnd->copy();
        }

        // Generate remaining slots after last break
        while ($currentTime->copy()->addMinutes($serviceDuration)->lte($dayEnd)) {
            $slotEnd = $currentTime->copy()->addMinutes($serviceDuration);

            $slot = [
                'start_time' => $currentTime->format('H:i'),
                'end_time' => $slotEnd->format('H:i'),
                'start_datetime' => $this->timezoneHandler->toUtc($currentTime)->toISOString(),
                'end_datetime' => $this->timezoneHandler->toUtc($slotEnd)->toISOString(),
                'duration_minutes' => $serviceDuration,
                'capacity' => $location->capacity,
                'is_available' => true,
                'service_id' => $service->id,
                'location_id' => $location->id
            ];

            $slots[] = $slot;
            $currentTime->addMinutes($slotDuration);
        }

        return $slots;
    }

    /**
     * Generate capacity-based slots (multiple bookings per slot)
     */
    public function generateCapacitySlots(
        Service $service,
        Location $location,
        Carbon $date,
        array $operatingHours,
        int $maxCapacityPerSlot
    ): array {
        $baseSlots = $this->generateDaySlots($service, $location, $date, $operatingHours);

        return array_map(function ($slot) use ($maxCapacityPerSlot) {
            $slot['max_capacity'] = $maxCapacityPerSlot;
            $slot['available_capacity'] = $maxCapacityPerSlot;
            $slot['supports_multiple_bookings'] = true;
            return $slot;
        }, $baseSlots);
    }

    /**
     * Generate slots for multiple services in the same time period
     */
    public function generateMultiServiceSlots(
        array $services,
        Location $location,
        Carbon $date,
        array $operatingHours
    ): array {
        $allSlots = [];

        foreach ($services as $service) {
            $serviceSlots = $this->generateDaySlots($service, $location, $date, $operatingHours);
            $allSlots = array_merge($allSlots, $serviceSlots);
        }

        // Sort by start time
        usort($allSlots, function ($a, $b) {
            return strcmp($a['start_datetime'], $b['start_datetime']);
        });

        return $allSlots;
    }

    /**
     * Generate slots for time block with specific parameters
     */
    protected function generateBlockSlots(
        Service $service,
        Location $location,
        Carbon $blockStart,
        Carbon $blockEnd,
        int $slotDuration,
        array $blockConfig = []
    ): array {
        $slots = [];
        $currentTime = $blockStart->copy();
        $serviceDuration = $service->duration_minutes;
        $bufferTime = $blockConfig['buffer_time'] ?? ($service->buffer_time_minutes ?? 0);

        while ($currentTime->copy()->addMinutes($serviceDuration)->lte($blockEnd)) {
            $slotEnd = $currentTime->copy()->addMinutes($serviceDuration);

            $slot = [
                'start_time' => $currentTime->format('H:i'),
                'end_time' => $slotEnd->format('H:i'),
                'start_datetime' => $this->timezoneHandler->toUtc($currentTime)->toISOString(),
                'end_datetime' => $this->timezoneHandler->toUtc($slotEnd)->toISOString(),
                'duration_minutes' => $serviceDuration,
                'capacity' => $location->capacity,
                'is_available' => true,
                'service_id' => $service->id,
                'location_id' => $location->id,
                'block_config' => $blockConfig
            ];

            $slots[] = $slot;
            $currentTime->addMinutes($serviceDuration + $bufferTime);
        }

        return $slots;
    }

    /**
     * Get slot duration for a service (considers service duration and minimum slot interval)
     */
    protected function getSlotDuration(Service $service): int
    {
        $serviceDuration = $service->duration_minutes;
        $bufferTime = $service->buffer_time_minutes ?? 0;
        $minSlotDuration = config('booking.min_slot_duration', 15);

        $totalDuration = $serviceDuration + $bufferTime;

        // Round up to nearest minimum slot duration
        return (int) ceil($totalDuration / $minSlotDuration) * $minSlotDuration;
    }

    /**
     * Calculate optimal slot spacing based on service characteristics
     */
    protected function calculateOptimalSpacing(Service $service): int
    {
        $duration = $service->duration_minutes;

        // For services under 30 minutes, use tighter spacing
        if ($duration <= 30) {
            return max(15, $duration);
        }

        // For longer services, use the full duration plus minimal buffer
        return $duration + min(15, intval($duration * 0.1));
    }
}