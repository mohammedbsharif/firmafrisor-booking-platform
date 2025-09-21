<?php

namespace App\Services\Availability;

use App\Models\Tenant\Location;
use App\Models\Tenant\AvailabilityRule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

/**
 * Weekly schedule processing and operating hours calculation
 * Handles complex availability rules and business hours
 */
class ScheduleCalculator
{
    protected TimezoneHandler $timezoneHandler;

    // Cache keys
    const OPERATING_HOURS_CACHE_KEY = 'operating_hours';
    const CACHE_TTL_HOURS = 24;

    // Day of week constants (Carbon uses 0=Sunday, 6=Saturday)
    const DAYS_OF_WEEK = [
        0 => 'sunday',
        1 => 'monday',
        2 => 'tuesday',
        3 => 'wednesday',
        4 => 'thursday',
        5 => 'friday',
        6 => 'saturday'
    ];

    public function __construct(TimezoneHandler $timezoneHandler)
    {
        $this->timezoneHandler = $timezoneHandler;
    }

    /**
     * Get operating hours for a specific date
     */
    public function getOperatingHours(Location $location, Carbon $date): ?array
    {
        $cacheKey = $this->generateOperatingHoursCacheKey($location->id, $date);

        return Cache::remember($cacheKey, self::CACHE_TTL_HOURS * 3600, function () use ($location, $date) {
            return $this->calculateOperatingHours($location, $date);
        });
    }

    /**
     * Check if a time period is within operating hours
     */
    public function isTimeWithinOperatingHours(Location $location, Carbon $startTime, Carbon $endTime): bool
    {
        $operatingHours = $this->getOperatingHours($location, $startTime);

        if (!$operatingHours) {
            return false; // Location is closed
        }

        // Convert to local timezone
        $localStart = $this->timezoneHandler->toLocal($startTime);
        $localEnd = $this->timezoneHandler->toLocal($endTime);

        // Check if both start and end times are on the same day
        if (!$localStart->isSameDay($localEnd)) {
            return false; // Don't allow bookings that span multiple days
        }

        $dayStart = $localStart->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $localStart->copy()->setTimeFromTimeString($operatingHours['end']);

        return $localStart->gte($dayStart) && $localEnd->lte($dayEnd);
    }

    /**
     * Get weekly schedule for a location
     */
    public function getWeeklySchedule(Location $location): array
    {
        $schedule = [];

        for ($dayOfWeek = 0; $dayOfWeek <= 6; $dayOfWeek++) {
            $dayName = self::DAYS_OF_WEEK[$dayOfWeek];
            $testDate = Carbon::now()->startOfWeek()->addDays($dayOfWeek);

            $operatingHours = $this->calculateOperatingHours($location, $testDate);

            $schedule[$dayName] = [
                'day_of_week' => $dayOfWeek,
                'day_name' => $dayName,
                'is_open' => $operatingHours !== null,
                'hours' => $operatingHours,
                'display_name' => ucfirst($dayName)
            ];
        }

        return $schedule;
    }

    /**
     * Calculate next opening time after a given date
     */
    public function getNextOpeningTime(Location $location, Carbon $afterDate): ?Carbon
    {
        $searchDate = $afterDate->copy();
        $maxSearchDays = 14; // Search up to 2 weeks ahead

        for ($i = 0; $i < $maxSearchDays; $i++) {
            $operatingHours = $this->getOperatingHours($location, $searchDate);

            if ($operatingHours) {
                $openingTime = $searchDate->copy()->setTimeFromTimeString($operatingHours['start']);

                // If it's today, check if opening time is still in the future
                if ($searchDate->isToday() && $openingTime->isPast()) {
                    $searchDate->addDay();
                    continue;
                }

                return $this->timezoneHandler->toLocal($openingTime);
            }

            $searchDate->addDay();
        }

        return null; // No opening hours found in the search period
    }

    /**
     * Calculate closing time for a given date
     */
    public function getClosingTime(Location $location, Carbon $date): ?Carbon
    {
        $operatingHours = $this->getOperatingHours($location, $date);

        if (!$operatingHours) {
            return null;
        }

        $closingTime = $date->copy()->setTimeFromTimeString($operatingHours['end']);
        return $this->timezoneHandler->toLocal($closingTime);
    }

    /**
     * Check if location is open at a specific time
     */
    public function isLocationOpen(Location $location, Carbon $dateTime): bool
    {
        $operatingHours = $this->getOperatingHours($location, $dateTime);

        if (!$operatingHours) {
            return false;
        }

        $localDateTime = $this->timezoneHandler->toLocal($dateTime);
        $dayStart = $localDateTime->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $localDateTime->copy()->setTimeFromTimeString($operatingHours['end']);

        return $localDateTime->between($dayStart, $dayEnd);
    }

    /**
     * Get available hours for a specific date
     */
    public function getAvailableHours(Location $location, Carbon $date): ?array
    {
        $operatingHours = $this->getOperatingHours($location, $date);

        if (!$operatingHours) {
            return null;
        }

        $localDate = $this->timezoneHandler->toLocal($date);
        $dayStart = $localDate->copy()->setTimeFromTimeString($operatingHours['start']);
        $dayEnd = $localDate->copy()->setTimeFromTimeString($operatingHours['end']);

        // If it's today, adjust start time to current time + minimum advance
        if ($localDate->isToday()) {
            $now = $this->timezoneHandler->now();
            $minAdvanceTime = $now->copy()->addHours(2); // Minimum 2 hours advance

            if ($dayStart->lt($minAdvanceTime)) {
                $dayStart = $minAdvanceTime;
            }
        }

        // Check if there are still available hours
        if ($dayStart->gte($dayEnd)) {
            return null;
        }

        return [
            'start' => $dayStart->format('H:i'),
            'end' => $dayEnd->format('H:i'),
            'start_datetime' => $dayStart->toISOString(),
            'end_datetime' => $dayEnd->toISOString(),
            'duration_minutes' => $dayStart->diffInMinutes($dayEnd)
        ];
    }

    /**
     * Calculate break periods within operating hours
     */
    public function getBreakPeriods(Location $location, Carbon $date): array
    {
        $breaks = [];

        // Get availability rules for breaks
        $breakRules = AvailabilityRule::where('location_id', $location->id)
            ->where('type', 'break')
            ->where('is_active', true)
            ->where(function ($query) use ($date) {
                $dayOfWeek = self::DAYS_OF_WEEK[$date->dayOfWeek];
                $query->whereJsonContains('days_of_week', $dayOfWeek)
                      ->orWhereNull('days_of_week');
            })
            ->get();

        foreach ($breakRules as $rule) {
            $breaks[] = [
                'start' => $rule->start_time,
                'end' => $rule->end_time,
                'name' => $rule->name ?? 'Break',
                'type' => $rule->break_type ?? 'general'
            ];
        }

        // Sort breaks by start time
        usort($breaks, function ($a, $b) {
            return strcmp($a['start'], $b['start']);
        });

        return $breaks;
    }

    /**
     * Calculate effective working hours excluding breaks
     */
    public function getEffectiveWorkingHours(Location $location, Carbon $date): ?array
    {
        $operatingHours = $this->getOperatingHours($location, $date);
        if (!$operatingHours) {
            return null;
        }

        $breaks = $this->getBreakPeriods($location, $date);
        if (empty($breaks)) {
            return $operatingHours; // No breaks, return full operating hours
        }

        $workingPeriods = [];
        $currentStart = $operatingHours['start'];

        foreach ($breaks as $break) {
            // Add working period before this break
            if ($currentStart < $break['start']) {
                $workingPeriods[] = [
                    'start' => $currentStart,
                    'end' => $break['start']
                ];
            }

            $currentStart = $break['end'];
        }

        // Add final working period after last break
        if ($currentStart < $operatingHours['end']) {
            $workingPeriods[] = [
                'start' => $currentStart,
                'end' => $operatingHours['end']
            ];
        }

        return [
            'periods' => $workingPeriods,
            'total_working_minutes' => $this->calculateTotalWorkingMinutes($workingPeriods),
            'break_periods' => $breaks
        ];
    }

    /**
     * Check if time falls within a break period
     */
    public function isDuringBreak(Location $location, Carbon $dateTime): bool
    {
        $breaks = $this->getBreakPeriods($location, $dateTime);
        $localTime = $this->timezoneHandler->toLocal($dateTime);
        $timeString = $localTime->format('H:i');

        foreach ($breaks as $break) {
            if ($timeString >= $break['start'] && $timeString < $break['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get operating hours for multiple days
     */
    public function getOperatingHoursRange(Location $location, Carbon $startDate, Carbon $endDate): array
    {
        $schedule = [];
        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $schedule[$currentDate->toDateString()] = [
                'date' => $currentDate->toDateString(),
                'day_name' => $currentDate->format('l'),
                'hours' => $this->getOperatingHours($location, $currentDate)
            ];

            $currentDate->addDay();
        }

        return $schedule;
    }

    /**
     * Calculate operating hours for a specific date
     */
    protected function calculateOperatingHours(Location $location, Carbon $date): ?array
    {
        $dayOfWeek = self::DAYS_OF_WEEK[$date->dayOfWeek];

        // Check for specific date overrides first
        $specificRule = AvailabilityRule::where('location_id', $location->id)
            ->where('type', 'hours')
            ->where('specific_date', $date->toDateString())
            ->where('is_active', true)
            ->first();

        if ($specificRule) {
            Log::debug('Using specific date rule', [
                'location_id' => $location->id,
                'date' => $date->toDateString(),
                'rule_id' => $specificRule->id
            ]);

            return $this->formatOperatingHours($specificRule);
        }

        // Check for regular weekly schedule
        $weeklyRule = AvailabilityRule::where('location_id', $location->id)
            ->where('type', 'hours')
            ->whereNull('specific_date')
            ->where('is_active', true)
            ->where(function ($query) use ($dayOfWeek) {
                $query->whereJsonContains('days_of_week', $dayOfWeek);
            })
            ->first();

        if ($weeklyRule) {
            Log::debug('Using weekly schedule rule', [
                'location_id' => $location->id,
                'date' => $date->toDateString(),
                'day_of_week' => $dayOfWeek,
                'rule_id' => $weeklyRule->id
            ]);

            return $this->formatOperatingHours($weeklyRule);
        }

        // Fallback to location default hours
        $defaultHours = $this->getLocationDefaultHours($location, $dayOfWeek);
        if ($defaultHours) {
            Log::debug('Using location default hours', [
                'location_id' => $location->id,
                'date' => $date->toDateString(),
                'day_of_week' => $dayOfWeek
            ]);

            return $defaultHours;
        }

        Log::debug('No operating hours found', [
            'location_id' => $location->id,
            'date' => $date->toDateString(),
            'day_of_week' => $dayOfWeek
        ]);

        return null; // Location is closed
    }

    /**
     * Format operating hours from availability rule
     */
    protected function formatOperatingHours(AvailabilityRule $rule): ?array
    {
        if (!$rule->start_time || !$rule->end_time) {
            return null;
        }

        return [
            'start' => $rule->start_time,
            'end' => $rule->end_time,
            'is_24_hour' => $rule->start_time === '00:00' && $rule->end_time === '23:59',
            'rule_id' => $rule->id
        ];
    }

    /**
     * Get location default hours (fallback)
     */
    protected function getLocationDefaultHours(Location $location, string $dayOfWeek): ?array
    {
        // Default business hours (can be configured per location)
        $defaultSchedule = [
            'monday' => ['09:00', '17:00'],
            'tuesday' => ['09:00', '17:00'],
            'wednesday' => ['09:00', '17:00'],
            'thursday' => ['09:00', '17:00'],
            'friday' => ['09:00', '17:00'],
            'saturday' => ['10:00', '16:00'],
            'sunday' => null // Closed on Sunday by default
        ];

        $hours = $defaultSchedule[$dayOfWeek] ?? null;

        if (!$hours) {
            return null;
        }

        return [
            'start' => $hours[0],
            'end' => $hours[1],
            'is_default' => true
        ];
    }

    /**
     * Generate cache key for operating hours
     */
    protected function generateOperatingHoursCacheKey(int $locationId, Carbon $date): string
    {
        return self::OPERATING_HOURS_CACHE_KEY . ":{$locationId}:{$date->toDateString()}";
    }

    /**
     * Calculate total working minutes from periods
     */
    protected function calculateTotalWorkingMinutes(array $workingPeriods): int
    {
        $totalMinutes = 0;

        foreach ($workingPeriods as $period) {
            $start = Carbon::createFromTimeString($period['start']);
            $end = Carbon::createFromTimeString($period['end']);
            $totalMinutes += $start->diffInMinutes($end);
        }

        return $totalMinutes;
    }

    /**
     * Clear operating hours cache for a location
     */
    public function clearOperatingHoursCache(int $locationId, ?Carbon $date = null): void
    {
        if ($date) {
            $cacheKey = $this->generateOperatingHoursCacheKey($locationId, $date);
            Cache::forget($cacheKey);
        } else {
            // Clear all operating hours cache for this location
            $pattern = self::OPERATING_HOURS_CACHE_KEY . ":{$locationId}:*";
            // Note: Redis implementation would use SCAN command to find matching keys
            // For file cache, you might need a different approach
        }
    }

    /**
     * Validate operating hours format
     */
    public function validateOperatingHours(string $startTime, string $endTime): array
    {
        $errors = [];

        // Validate time format
        if (!preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $startTime)) {
            $errors[] = 'Invalid start time format. Use HH:MM format.';
        }

        if (!preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $endTime)) {
            $errors[] = 'Invalid end time format. Use HH:MM format.';
        }

        // Validate logical sequence
        if (empty($errors)) {
            $start = Carbon::createFromTimeString($startTime);
            $end = Carbon::createFromTimeString($endTime);

            if ($end->lte($start)) {
                $errors[] = 'End time must be after start time.';
            }

            if ($start->diffInHours($end) > 16) {
                $errors[] = 'Operating hours cannot exceed 16 hours per day.';
            }
        }

        return [
            'is_valid' => empty($errors),
            'errors' => $errors
        ];
    }
}