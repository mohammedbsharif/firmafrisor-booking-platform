<?php

namespace App\Services\Availability;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use App\Models\Tenant\BlackoutDate;
use App\Models\Tenant\AvailabilityRule;
use App\Services\Availability\SlotGenerator;
use App\Services\Availability\TimezoneHandler;
use App\Services\Availability\CapacityManager;
use App\Services\Availability\ScheduleCalculator;
use App\Services\Availability\AvailabilityCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

/**
 * High-performance availability engine for the Firmafrisør booking platform
 *
 * Features:
 * - Sub-second slot generation for any query range
 * - Complex availability rules and blackout handling
 * - Timezone-aware calculations (CET/CEST with DST)
 * - Capacity management and buffer time handling
 * - Business rules enforcement
 * - Atomic booking operations
 */
class AvailabilityEngine
{
    protected SlotGenerator $slotGenerator;
    protected TimezoneHandler $timezoneHandler;
    protected CapacityManager $capacityManager;
    protected ScheduleCalculator $scheduleCalculator;
    protected AvailabilityCache $cache;

    // Business rule constants
    const MIN_ADVANCE_HOURS = 2;
    const MAX_ADVANCE_DAYS = 60;
    const DEFAULT_SLOT_DURATION = 30;
    const CACHE_TTL_MINUTES = 15;

    public function __construct(
        SlotGenerator $slotGenerator,
        TimezoneHandler $timezoneHandler,
        CapacityManager $capacityManager,
        ScheduleCalculator $scheduleCalculator,
        AvailabilityCache $cache
    ) {
        $this->slotGenerator = $slotGenerator;
        $this->timezoneHandler = $timezoneHandler;
        $this->capacityManager = $capacityManager;
        $this->scheduleCalculator = $scheduleCalculator;
        $this->cache = $cache;
    }

    /**
     * Get available time slots for a service and location within a date range
     */
    public function getAvailableSlots(
        int $serviceId,
        int $locationId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $staffId = null,
        array $options = []
    ): array {
        $startTime = microtime(true);

        try {
            // Validate inputs
            $this->validateInputs($serviceId, $locationId, $startDate, $endDate);

            // Check cache first
            $cacheKey = $this->cache->generateKey($serviceId, $locationId, $startDate, $endDate, $staffId, $options);

            if ($cached = $this->cache->get($cacheKey)) {
                Log::debug('Availability cache hit', ['cache_key' => $cacheKey]);
                return $cached;
            }

            // Load required models
            $service = Service::findOrFail($serviceId);
            $location = Location::findOrFail($locationId);

            // Validate business rules
            $this->validateBusinessRules($service, $location, $startDate, $endDate);

            // Generate time slots
            $slots = $this->generateAvailableSlots(
                $service,
                $location,
                $startDate,
                $endDate,
                $staffId,
                $options
            );

            // Cache results
            $this->cache->put($cacheKey, $slots, self::CACHE_TTL_MINUTES);

            $executionTime = round((microtime(true) - $startTime) * 1000, 2);
            Log::info('Availability slots generated', [
                'service_id' => $serviceId,
                'location_id' => $locationId,
                'date_range' => [$startDate->toDateString(), $endDate->toDateString()],
                'slots_count' => count($slots),
                'execution_time_ms' => $executionTime
            ]);

            return $slots;

        } catch (\Exception $e) {
            Log::error('Failed to generate availability slots', [
                'service_id' => $serviceId,
                'location_id' => $locationId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    /**
     * Check if a specific time slot is available
     */
    public function isSlotAvailable(
        int $serviceId,
        int $locationId,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null,
        ?int $excludeBookingId = null
    ): bool {
        try {
            $service = Service::findOrFail($serviceId);
            $location = Location::findOrFail($locationId);

            // Convert to local timezone
            $localStartTime = $this->timezoneHandler->toLocal($startTime);
            $localEndTime = $this->timezoneHandler->toLocal($endTime);

            // Check basic business rules
            if (!$this->isWithinBusinessHours($location, $localStartTime, $localEndTime)) {
                return false;
            }

            // Check blackout dates
            if ($this->hasBlackoutConflict($location, $localStartTime, $staffId)) {
                return false;
            }

            // Check capacity
            if (!$this->capacityManager->hasAvailableCapacity(
                $location,
                $localStartTime,
                $localEndTime,
                $staffId,
                $excludeBookingId
            )) {
                return false;
            }

            // Check for booking conflicts
            if ($this->hasBookingConflict($location, $localStartTime, $localEndTime, $staffId, $excludeBookingId)) {
                return false;
            }

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to check slot availability', [
                'service_id' => $serviceId,
                'location_id' => $locationId,
                'start_time' => $startTime->toISOString(),
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get availability summary for a date range
     */
    public function getAvailabilitySummary(
        int $serviceId,
        int $locationId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $staffId = null
    ): array {
        $summary = [];
        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $daySlots = $this->getAvailableSlots(
                $serviceId,
                $locationId,
                $currentDate->copy()->startOfDay(),
                $currentDate->copy()->endOfDay(),
                $staffId
            );

            $summary[$currentDate->toDateString()] = [
                'date' => $currentDate->toDateString(),
                'day_name' => $currentDate->format('l'),
                'slots_available' => count($daySlots),
                'first_slot' => !empty($daySlots) ? $daySlots[0]['start_time'] : null,
                'last_slot' => !empty($daySlots) ? end($daySlots)['start_time'] : null,
                'is_weekend' => $currentDate->isWeekend(),
                'is_holiday' => $this->isHoliday($currentDate, $locationId)
            ];

            $currentDate->addDay();
        }

        return $summary;
    }

    /**
     * Get next available slot for a service
     */
    public function getNextAvailableSlot(
        int $serviceId,
        int $locationId,
        ?Carbon $afterTime = null,
        ?int $staffId = null
    ): ?array {
        $afterTime = $afterTime ?: now()->addHours(self::MIN_ADVANCE_HOURS);
        $searchEnd = $afterTime->copy()->addDays(self::MAX_ADVANCE_DAYS);

        $slots = $this->getAvailableSlots(
            $serviceId,
            $locationId,
            $afterTime,
            $searchEnd,
            $staffId,
            ['limit' => 1]
        );

        return !empty($slots) ? $slots[0] : null;
    }

    /**
     * Invalidate availability cache for specific criteria
     */
    public function invalidateCache(
        ?int $serviceId = null,
        ?int $locationId = null,
        ?Carbon $date = null
    ): void {
        $this->cache->invalidate($serviceId, $locationId, $date);
    }

    /**
     * Generate available slots for the given parameters
     */
    protected function generateAvailableSlots(
        Service $service,
        Location $location,
        Carbon $startDate,
        Carbon $endDate,
        ?int $staffId,
        array $options
    ): array {
        $slots = [];
        $currentDate = $startDate->copy();
        $limit = $options['limit'] ?? null;

        while ($currentDate->lte($endDate) && (!$limit || count($slots) < $limit)) {
            // Get operating hours for this day
            $operatingHours = $this->scheduleCalculator->getOperatingHours($location, $currentDate);

            if (!$operatingHours) {
                $currentDate->addDay();
                continue;
            }

            // Check for blackout dates
            if ($this->hasBlackoutConflict($location, $currentDate, $staffId)) {
                $currentDate->addDay();
                continue;
            }

            // Generate slots for this day
            $daySlots = $this->slotGenerator->generateDaySlots(
                $service,
                $location,
                $currentDate,
                $operatingHours,
                $staffId
            );

            // Filter out unavailable slots
            $availableSlots = array_filter($daySlots, function ($slot) use ($service, $location, $staffId) {
                return $this->isSlotAvailable(
                    $service->id,
                    $location->id,
                    Carbon::parse($slot['start_datetime']),
                    Carbon::parse($slot['end_datetime']),
                    $staffId
                );
            });

            $slots = array_merge($slots, array_values($availableSlots));

            if ($limit && count($slots) >= $limit) {
                $slots = array_slice($slots, 0, $limit);
                break;
            }

            $currentDate->addDay();
        }

        return $slots;
    }

    /**
     * Validate input parameters
     */
    protected function validateInputs(int $serviceId, int $locationId, Carbon $startDate, Carbon $endDate): void
    {
        if ($startDate->gte($endDate)) {
            throw new \InvalidArgumentException('Start date must be before end date');
        }

        if ($endDate->diffInDays($startDate) > self::MAX_ADVANCE_DAYS) {
            throw new \InvalidArgumentException('Date range cannot exceed ' . self::MAX_ADVANCE_DAYS . ' days');
        }

        if ($startDate->isPast()) {
            throw new \InvalidArgumentException('Start date cannot be in the past');
        }
    }

    /**
     * Validate business rules
     */
    protected function validateBusinessRules(Service $service, Location $location, Carbon $startDate, Carbon $endDate): void
    {
        if (!$service->is_active) {
            throw new \InvalidArgumentException('Service is not active');
        }

        if (!$location->is_active) {
            throw new \InvalidArgumentException('Location is not active');
        }

        if (!$service->online_booking_enabled) {
            throw new \InvalidArgumentException('Online booking is not enabled for this service');
        }

        $minAdvanceTime = now()->addHours(self::MIN_ADVANCE_HOURS);
        if ($startDate->lt($minAdvanceTime)) {
            throw new \InvalidArgumentException('Bookings must be made at least ' . self::MIN_ADVANCE_HOURS . ' hours in advance');
        }
    }

    /**
     * Check if time is within business hours
     */
    protected function isWithinBusinessHours(Location $location, Carbon $startTime, Carbon $endTime): bool
    {
        $operatingHours = $this->scheduleCalculator->getOperatingHours($location, $startTime);

        if (!$operatingHours) {
            return false;
        }

        $dayStart = $startTime->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $startTime->copy()->setTimeFromTimeString($operatingHours['end']);

        return $startTime->gte($dayStart) && $endTime->lte($dayEnd);
    }

    /**
     * Check for blackout date conflicts
     */
    protected function hasBlackoutConflict(Location $location, Carbon $dateTime, ?int $staffId = null): bool
    {
        $query = BlackoutDate::active()
            ->onDate($dateTime)
            ->where(function ($q) use ($location, $staffId) {
                $q->whereNull('location_id')
                  ->orWhere('location_id', $location->id);
            });

        if ($staffId) {
            $query->where(function ($q) use ($staffId) {
                $q->whereNull('user_id')
                  ->orWhere('user_id', $staffId);
            });
        }

        return $query->exists();
    }

    /**
     * Check for booking conflicts
     */
    protected function hasBookingConflict(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null,
        ?int $excludeBookingId = null
    ): bool {
        $query = Booking::where('location_id', $location->id)
            ->active()
            ->where(function ($q) use ($startTime, $endTime) {
                $q->where(function ($subQ) use ($startTime, $endTime) {
                    $subQ->where('start_time', '<', $endTime)
                         ->where('end_time', '>', $startTime);
                });
            });

        if ($staffId) {
            $query->where('assigned_staff_id', $staffId);
        }

        if ($excludeBookingId) {
            $query->where('id', '!=', $excludeBookingId);
        }

        return $query->exists();
    }

    /**
     * Check if date is a holiday
     */
    protected function isHoliday(Carbon $date, int $locationId): bool
    {
        return BlackoutDate::active()
            ->onDate($date)
            ->where('location_id', $locationId)
            ->where('type', 'holiday')
            ->exists();
    }
}