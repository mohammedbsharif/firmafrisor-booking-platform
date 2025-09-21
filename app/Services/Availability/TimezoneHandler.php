<?php

namespace App\Services\Availability;

use Carbon\Carbon;
use Carbon\CarbonTimeZone;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

/**
 * Timezone conversion utilities for Denmark (CET/CEST)
 * Handles DST transitions and proper timezone conversions
 */
class TimezoneHandler
{
    const DENMARK_TIMEZONE = 'Europe/Copenhagen';
    const UTC_TIMEZONE = 'UTC';

    // DST transition dates cache key
    const DST_CACHE_KEY = 'dst_transitions_';
    const DST_CACHE_TTL = 86400; // 24 hours

    protected string $localTimezone;

    public function __construct(string $localTimezone = self::DENMARK_TIMEZONE)
    {
        $this->localTimezone = $localTimezone;
    }

    /**
     * Get current time in local timezone
     */
    public function now(): Carbon
    {
        return Carbon::now($this->localTimezone);
    }

    /**
     * Convert UTC time to local timezone
     */
    public function toLocal(Carbon $utcTime): Carbon
    {
        return $utcTime->copy()->setTimezone($this->localTimezone);
    }

    /**
     * Convert local time to UTC
     */
    public function toUTC(Carbon $localTime): Carbon
    {
        // Ensure the time is in the correct local timezone first
        if ($localTime->getTimezone()->getName() !== $this->localTimezone) {
            $localTime = $localTime->copy()->setTimezone($this->localTimezone);
        }

        return $localTime->copy()->setTimezone(self::UTC_TIMEZONE);
    }

    /**
     * Parse time string in local timezone
     */
    public function parseTimeInTimezone(string $timeString, ?string $timezone = null): Carbon
    {
        $tz = $timezone ?? $this->localTimezone;

        try {
            return Carbon::parse($timeString, $tz);
        } catch (\Exception $e) {
            Log::error('Failed to parse time in timezone', [
                'time_string' => $timeString,
                'timezone' => $tz,
                'error' => $e->getMessage()
            ]);
            throw new \InvalidArgumentException("Invalid time string: {$timeString}");
        }
    }

    /**
     * Convert time between timezones
     */
    public function convertTimezone(Carbon $time, string $fromTimezone, string $toTimezone): Carbon
    {
        return $time->copy()
            ->setTimezone($fromTimezone)
            ->setTimezone($toTimezone);
    }

    /**
     * Check if a date is during DST in Denmark
     */
    public function isDST(Carbon $date): bool
    {
        $localDate = $this->toLocal($date);
        return $localDate->isDST();
    }

    /**
     * Get timezone offset for a specific date
     */
    public function getTimezoneOffset(Carbon $date): int
    {
        $localDate = $this->toLocal($date);
        return $localDate->getOffset();
    }

    /**
     * Get DST transition dates for a year
     */
    public function getDSTTransitions(int $year): array
    {
        $cacheKey = self::DST_CACHE_KEY . $year;

        return Cache::remember($cacheKey, self::DST_CACHE_TTL, function () use ($year) {
            $timezone = new \DateTimeZone($this->localTimezone);
            $transitions = $timezone->getTransitions(
                mktime(0, 0, 0, 1, 1, $year),
                mktime(0, 0, 0, 12, 31, $year)
            );

            $dstTransitions = [];
            foreach ($transitions as $transition) {
                if (isset($transition['isdst'])) {
                    $dstTransitions[] = [
                        'date' => Carbon::createFromTimestamp($transition['ts'], $this->localTimezone),
                        'is_dst' => $transition['isdst'],
                        'offset' => $transition['offset'],
                        'abbreviation' => $transition['abbr']
                    ];
                }
            }

            return $dstTransitions;
        });
    }

    /**
     * Handle DST transition edge cases
     */
    public function handleDSTTransition(Carbon $dateTime): Carbon
    {
        $transitions = $this->getDSTTransitions($dateTime->year);

        foreach ($transitions as $transition) {
            $transitionDate = $transition['date'];

            // Check if the time is within 2 hours of a DST transition
            if (abs($dateTime->diffInHours($transitionDate)) <= 2) {
                Log::info('DST transition detected', [
                    'original_time' => $dateTime->toISOString(),
                    'transition_date' => $transitionDate->toISOString(),
                    'is_dst' => $transition['is_dst']
                ]);

                // Handle spring forward (time jumps from 2:00 to 3:00)
                if ($transition['is_dst'] && $dateTime->hour === 2) {
                    return $dateTime->copy()->addHour(); // Jump to 3:00
                }

                // Handle fall back (time repeats from 2:00 to 3:00)
                if (!$transition['is_dst'] && $dateTime->hour === 2) {
                    // Use the first occurrence (standard time)
                    return $dateTime->copy()->subHour()->addHour();
                }
            }
        }

        return $dateTime;
    }

    /**
     * Get next DST transition after given date
     */
    public function getNextDSTTransition(Carbon $date): ?array
    {
        $transitions = $this->getDSTTransitions($date->year);

        foreach ($transitions as $transition) {
            if ($transition['date']->gt($date)) {
                return $transition;
            }
        }

        // Check next year
        $nextYearTransitions = $this->getDSTTransitions($date->year + 1);
        return !empty($nextYearTransitions) ? $nextYearTransitions[0] : null;
    }

    /**
     * Get previous DST transition before given date
     */
    public function getPreviousDSTTransition(Carbon $date): ?array
    {
        $transitions = array_reverse($this->getDSTTransitions($date->year));

        foreach ($transitions as $transition) {
            if ($transition['date']->lt($date)) {
                return $transition;
            }
        }

        // Check previous year
        $prevYearTransitions = $this->getDSTTransitions($date->year - 1);
        return !empty($prevYearTransitions) ? end($prevYearTransitions) : null;
    }

    /**
     * Check if time falls in DST gap (spring forward)
     */
    public function isInDSTGap(Carbon $dateTime): bool
    {
        $transitions = $this->getDSTTransitions($dateTime->year);

        foreach ($transitions as $transition) {
            if ($transition['is_dst']) {
                $gapStart = $transition['date'];
                $gapEnd = $gapStart->copy()->addHour();

                if ($dateTime->between($gapStart, $gapEnd)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if time falls in DST overlap (fall back)
     */
    public function isInDSTOverlap(Carbon $dateTime): bool
    {
        $transitions = $this->getDSTTransitions($dateTime->year);

        foreach ($transitions as $transition) {
            if (!$transition['is_dst']) {
                $overlapStart = $transition['date']->copy()->subHour();
                $overlapEnd = $transition['date'];

                if ($dateTime->between($overlapStart, $overlapEnd)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Format time with timezone information
     */
    public function formatWithTimezone(Carbon $dateTime, string $format = 'Y-m-d H:i:s T'): string
    {
        $localTime = $this->toLocal($dateTime);
        return $localTime->format($format);
    }

    /**
     * Get timezone abbreviation for a specific date
     */
    public function getTimezoneAbbreviation(Carbon $date): string
    {
        $localDate = $this->toLocal($date);
        return $localDate->format('T');
    }

    /**
     * Calculate time difference accounting for DST
     */
    public function diffInMinutesWithDST(Carbon $start, Carbon $end): int
    {
        // Convert both times to the same timezone
        $localStart = $this->toLocal($start);
        $localEnd = $this->toLocal($end);

        // Check if there's a DST transition between the dates
        $transitions = $this->getDSTTransitions($localStart->year);
        if ($localStart->year !== $localEnd->year) {
            $transitions = array_merge($transitions, $this->getDSTTransitions($localEnd->year));
        }

        $dstAdjustment = 0;
        foreach ($transitions as $transition) {
            $transitionDate = $transition['date'];

            if ($transitionDate->between($localStart, $localEnd)) {
                // Spring forward: lose an hour
                if ($transition['is_dst']) {
                    $dstAdjustment -= 60;
                }
                // Fall back: gain an hour
                else {
                    $dstAdjustment += 60;
                }
            }
        }

        return $localStart->diffInMinutes($localEnd) + $dstAdjustment;
    }

    /**
     * Add duration accounting for DST transitions
     */
    public function addMinutesWithDST(Carbon $dateTime, int $minutes): Carbon
    {
        $result = $this->toLocal($dateTime)->copy()->addMinutes($minutes);

        // Check if the addition crosses a DST transition
        $original = $this->toLocal($dateTime);

        if ($this->isDST($original) !== $this->isDST($result)) {
            $transition = $this->getNextDSTTransition($original);

            if ($transition && $result->gt($transition['date'])) {
                Log::debug('DST transition crossed during addition', [
                    'original' => $original->toISOString(),
                    'result' => $result->toISOString(),
                    'transition' => $transition['date']->toISOString(),
                    'minutes_added' => $minutes
                ]);
            }
        }

        return $result;
    }

    /**
     * Get business day boundaries accounting for DST
     */
    public function getBusinessDayBoundaries(Carbon $date, string $startTime = '08:00', string $endTime = '18:00'): array
    {
        $localDate = $this->toLocal($date)->startOfDay();

        $dayStart = $localDate->copy()->setTimeFromTimeString($startTime);
        $dayEnd = $localDate->copy()->setTimeFromTimeString($endTime);

        // Handle DST transitions
        $dayStart = $this->handleDSTTransition($dayStart);
        $dayEnd = $this->handleDSTTransition($dayEnd);

        return [
            'start' => $dayStart,
            'end' => $dayEnd,
            'start_utc' => $this->toUTC($dayStart),
            'end_utc' => $this->toUTC($dayEnd),
            'is_dst_start' => $this->isDST($dayStart),
            'is_dst_end' => $this->isDST($dayEnd)
        ];
    }

    /**
     * Validate timezone string
     */
    public function isValidTimezone(string $timezone): bool
    {
        try {
            new \DateTimeZone($timezone);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get current timezone
     */
    public function getTimezone(): string
    {
        return $this->localTimezone;
    }

    /**
     * Set timezone for this instance
     */
    public function setTimezone(string $timezone): void
    {
        if (!$this->isValidTimezone($timezone)) {
            throw new \InvalidArgumentException("Invalid timezone: {$timezone}");
        }

        $this->localTimezone = $timezone;
    }

    /**
     * Get all supported timezones for Denmark/Europe
     */
    public function getSupportedTimezones(): array
    {
        return [
            'Europe/Copenhagen' => 'Copenhagen (CET/CEST)',
            'Europe/Berlin' => 'Berlin (CET/CEST)',
            'Europe/Stockholm' => 'Stockholm (CET/CEST)',
            'Europe/Oslo' => 'Oslo (CET/CEST)',
            'UTC' => 'UTC'
        ];
    }

    /**
     * Debug timezone information for a specific date
     */
    public function debugTimezoneInfo(Carbon $dateTime): array
    {
        $local = $this->toLocal($dateTime);
        $utc = $this->toUTC($dateTime);

        return [
            'input' => $dateTime->toISOString(),
            'local_time' => $local->toISOString(),
            'utc_time' => $utc->toISOString(),
            'is_dst' => $this->isDST($dateTime),
            'offset_hours' => $this->getTimezoneOffset($dateTime) / 3600,
            'abbreviation' => $this->getTimezoneAbbreviation($dateTime),
            'in_dst_gap' => $this->isInDSTGap($local),
            'in_dst_overlap' => $this->isInDSTOverlap($local),
            'timezone' => $this->localTimezone
        ];
    }
}