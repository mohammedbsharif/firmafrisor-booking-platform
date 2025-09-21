<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Service;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class PolicyService
{
    /**
     * Check if booking can be cancelled according to policy
     */
    public function canCancelBooking(Booking $booking, array $context = []): array
    {
        // Check basic booking state
        if ($booking->status === Booking::STATUS_CANCELLED) {
            return [
                'allowed' => false,
                'reason' => 'Booking er allerede aflyst',
                'code' => 'already_cancelled'
            ];
        }

        if ($booking->status === Booking::STATUS_COMPLETED) {
            return [
                'allowed' => false,
                'reason' => 'Booking er allerede gennemført',
                'code' => 'already_completed'
            ];
        }

        if ($booking->status === Booking::STATUS_NO_SHOW) {
            return [
                'allowed' => false,
                'reason' => 'Booking er markeret som ikke mødt op',
                'code' => 'no_show'
            ];
        }

        // Check if booking is in the past
        if ($booking->start_time->isPast()) {
            return [
                'allowed' => false,
                'reason' => 'Kan ikke aflyse bookinger der allerede er startet',
                'code' => 'booking_started'
            ];
        }

        // Get cancellation policy
        $policy = $this->getCancellationPolicy($booking);

        // Check grace period (allow cancellation within X minutes of booking)
        if ($booking->created_at->diffInMinutes(now()) <= $policy['grace_period_minutes']) {
            return [
                'allowed' => true,
                'reason' => 'Inden for aflysningsfrist efter booking',
                'code' => 'grace_period',
                'policy' => $policy
            ];
        }

        // Check minimum notice period
        $deadline = $booking->start_time->subHours($policy['hours_before']);

        if (now()->isAfter($deadline)) {
            return [
                'allowed' => false,
                'reason' => "Aflysning skal ske senest {$policy['hours_before']} timer før tiden",
                'code' => 'too_late',
                'policy' => $policy,
                'deadline' => $deadline->format('d/m/Y H:i')
            ];
        }

        // Check for special conditions
        if ($this->isHolidayPeriod($booking->start_time)) {
            $holidayHours = $policy['holiday_hours_before'] ?? $policy['hours_before'] * 2;
            $holidayDeadline = $booking->start_time->subHours($holidayHours);

            if (now()->isAfter($holidayDeadline)) {
                return [
                    'allowed' => false,
                    'reason' => "I højsæsonen skal aflysning ske senest {$holidayHours} timer før tiden",
                    'code' => 'holiday_period',
                    'policy' => $policy,
                    'deadline' => $holidayDeadline->format('d/m/Y H:i')
                ];
            }
        }

        return [
            'allowed' => true,
            'reason' => 'Aflysning tilladt',
            'code' => 'allowed',
            'policy' => $policy
        ];
    }

    /**
     * Check if booking can be rescheduled according to policy
     */
    public function canRescheduleBooking(Booking $booking, array $context = []): array
    {
        // Check basic booking state
        if (in_array($booking->status, [
            Booking::STATUS_CANCELLED,
            Booking::STATUS_COMPLETED,
            Booking::STATUS_NO_SHOW
        ])) {
            return [
                'allowed' => false,
                'reason' => 'Booking kan ikke flyttes i sin nuværende tilstand',
                'code' => 'invalid_status'
            ];
        }

        // Check if booking is in the past
        if ($booking->start_time->isPast()) {
            return [
                'allowed' => false,
                'reason' => 'Kan ikke flytte bookinger der allerede er startet',
                'code' => 'booking_started'
            ];
        }

        // Get reschedule policy
        $policy = $this->getReschedulePolicy($booking);

        // Check maximum reschedules
        if ($booking->reschedule_count >= $policy['max_reschedules']) {
            return [
                'allowed' => false,
                'reason' => "Maximum antal flytninger ({$policy['max_reschedules']}) er nået",
                'code' => 'max_reschedules_reached',
                'policy' => $policy
            ];
        }

        // Check minimum notice period
        $deadline = $booking->start_time->subHours($policy['hours_before']);

        if (now()->isAfter($deadline)) {
            return [
                'allowed' => false,
                'reason' => "Flytning skal ske senest {$policy['hours_before']} timer før tiden",
                'code' => 'too_late',
                'policy' => $policy,
                'deadline' => $deadline->format('d/m/Y H:i')
            ];
        }

        // Check reschedule window (how far into future can be rescheduled)
        $windowEnd = now()->addDays($policy['window_days']);
        if (isset($context['new_date']) && Carbon::parse($context['new_date'])->isAfter($windowEnd)) {
            return [
                'allowed' => false,
                'reason' => "Kan kun flytte til senest {$policy['window_days']} dage frem",
                'code' => 'window_exceeded',
                'policy' => $policy
            ];
        }

        return [
            'allowed' => true,
            'reason' => 'Flytning tilladt',
            'code' => 'allowed',
            'policy' => $policy
        ];
    }

    /**
     * Get cancellation policy for a booking
     */
    protected function getCancellationPolicy(Booking $booking): array
    {
        $service = $booking->service;

        // Service-specific policy
        $servicePolicy = [
            'hours_before' => $service->cancellation_hours ?? 2,
            'grace_period_minutes' => $service->grace_period_minutes ?? 15,
            'holiday_hours_before' => $service->holiday_cancellation_hours ?? null,
        ];

        // Global tenant policy
        $tenantPolicy = Cache::remember(
            'tenant_cancellation_policy',
            3600,
            fn() => config('booking.cancellation', [
                'default_hours_before' => 2,
                'grace_period_minutes' => 15,
                'holiday_hours_before' => 24,
                'weekend_hours_before' => 4,
            ])
        );

        return array_merge($tenantPolicy, array_filter($servicePolicy));
    }

    /**
     * Get reschedule policy for a booking
     */
    protected function getReschedulePolicy(Booking $booking): array
    {
        $service = $booking->service;

        // Service-specific policy
        $servicePolicy = [
            'hours_before' => $service->cancellation_hours ?? 2,
            'max_reschedules' => $service->max_reschedules ?? 2,
            'window_days' => $service->reschedule_window_days ?? 60,
            'same_service_only' => $service->same_service_reschedule ?? true,
        ];

        // Global tenant policy
        $tenantPolicy = Cache::remember(
            'tenant_reschedule_policy',
            3600,
            fn() => config('booking.reschedule', [
                'default_hours_before' => 2,
                'max_reschedules' => 2,
                'window_days' => 60,
                'same_service_only' => true,
                'same_location_only' => false,
            ])
        );

        return array_merge($tenantPolicy, array_filter($servicePolicy));
    }

    /**
     * Check if date is in holiday period
     */
    protected function isHolidayPeriod(Carbon $date): bool
    {
        $holidayPeriods = Cache::remember(
            'holiday_periods',
            86400, // 24 hours
            fn() => config('booking.holiday_periods', [
                // Christmas/New Year
                ['start' => '12-20', 'end' => '01-05'],
                // Easter (approximate)
                ['start' => '03-25', 'end' => '04-15'],
                // Summer vacation
                ['start' => '06-15', 'end' => '08-15'],
            ])
        );

        foreach ($holidayPeriods as $period) {
            $start = Carbon::createFromFormat('m-d', $period['start'])->year($date->year);
            $end = Carbon::createFromFormat('m-d', $period['end']);

            // Handle year transition (e.g., Christmas to New Year)
            if ($start->month > $end->month) {
                $end = $end->year($date->year + 1);
            } else {
                $end = $end->year($date->year);
            }

            if ($date->between($start, $end)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if time slot is available for reschedule
     */
    public function isTimeSlotAvailable(Booking $booking, Carbon $newStartTime, int $durationMinutes = null): array
    {
        $duration = $durationMinutes ?? $booking->duration_minutes;
        $newEndTime = $newStartTime->copy()->addMinutes($duration);

        // Check if staff member is available
        if ($booking->assigned_staff_id) {
            $conflictingBookings = Booking::where('assigned_staff_id', $booking->assigned_staff_id)
                ->where('id', '!=', $booking->id)
                ->active()
                ->where(function ($query) use ($newStartTime, $newEndTime) {
                    $query->whereBetween('start_time', [$newStartTime, $newEndTime])
                        ->orWhereBetween('end_time', [$newStartTime, $newEndTime])
                        ->orWhere(function ($subQuery) use ($newStartTime, $newEndTime) {
                            $subQuery->where('start_time', '<=', $newStartTime)
                                    ->where('end_time', '>=', $newEndTime);
                        });
                })
                ->exists();

            if ($conflictingBookings) {
                return [
                    'available' => false,
                    'reason' => 'Medarbejderen er ikke ledig på det tidspunkt',
                    'code' => 'staff_unavailable'
                ];
            }
        }

        // Check location capacity
        $locationBookings = Booking::where('location_id', $booking->location_id)
            ->where('id', '!=', $booking->id)
            ->active()
            ->where(function ($query) use ($newStartTime, $newEndTime) {
                $query->whereBetween('start_time', [$newStartTime, $newEndTime])
                    ->orWhereBetween('end_time', [$newStartTime, $newEndTime])
                    ->orWhere(function ($subQuery) use ($newStartTime, $newEndTime) {
                        $subQuery->where('start_time', '<=', $newStartTime)
                                ->where('end_time', '>=', $newEndTime);
                    });
            })
            ->count();

        $locationCapacity = $booking->location->capacity ?? 10;

        if ($locationBookings >= $locationCapacity) {
            return [
                'available' => false,
                'reason' => 'Lokationen er fuldt booket på det tidspunkt',
                'code' => 'location_full'
            ];
        }

        // Check business hours
        if (!$this->isWithinBusinessHours($newStartTime, $newEndTime, $booking->location_id)) {
            return [
                'available' => false,
                'reason' => 'Tidspunktet er uden for åbningstid',
                'code' => 'outside_business_hours'
            ];
        }

        return [
            'available' => true,
            'reason' => 'Tidspunkt tilgængeligt',
            'code' => 'available'
        ];
    }

    /**
     * Check if time is within business hours
     */
    protected function isWithinBusinessHours(Carbon $startTime, Carbon $endTime, int $locationId): bool
    {
        // This would typically check against the location's business hours
        // For now, simple check for reasonable hours
        $dayOfWeek = $startTime->dayOfWeek;
        $startHour = $startTime->hour;
        $endHour = $endTime->hour;

        // Basic business hours (9 AM to 6 PM, Monday to Friday)
        if ($dayOfWeek >= 1 && $dayOfWeek <= 5) {
            return $startHour >= 9 && $endHour <= 18;
        }

        // Weekend hours (10 AM to 4 PM, Saturday only)
        if ($dayOfWeek === 6) {
            return $startHour >= 10 && $endHour <= 16;
        }

        // Closed on Sunday
        return false;
    }

    /**
     * Get available time slots for reschedule
     */
    public function getAvailableTimeSlots(Booking $booking, Carbon $date, int $durationMinutes = null): array
    {
        $duration = $durationMinutes ?? $booking->duration_minutes;
        $timeSlots = [];

        // Generate time slots for the day (every 30 minutes)
        $current = $date->copy()->hour(9)->minute(0)->second(0);
        $endOfDay = $date->copy()->hour(18)->minute(0)->second(0);

        while ($current->isBefore($endOfDay)) {
            $slotEnd = $current->copy()->addMinutes($duration);

            if ($slotEnd->isAfter($endOfDay)) {
                break;
            }

            $availability = $this->isTimeSlotAvailable($booking, $current, $duration);

            if ($availability['available']) {
                $timeSlots[] = [
                    'start_time' => $current->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                    'start_datetime' => $current->toISOString(),
                    'available' => true
                ];
            }

            $current->addMinutes(30);
        }

        return $timeSlots;
    }

    /**
     * Validate reschedule request
     */
    public function validateRescheduleRequest(Booking $booking, array $request): array
    {
        // Check if reschedule is allowed
        $rescheduleCheck = $this->canRescheduleBooking($booking, $request);
        if (!$rescheduleCheck['allowed']) {
            return $rescheduleCheck;
        }

        // Validate new date/time
        if (!isset($request['new_start_time'])) {
            return [
                'allowed' => false,
                'reason' => 'Nyt tidspunkt skal angives',
                'code' => 'missing_new_time'
            ];
        }

        $newStartTime = Carbon::parse($request['new_start_time']);

        // Check if new time is in the future
        if ($newStartTime->isPast()) {
            return [
                'allowed' => false,
                'reason' => 'Kan ikke flytte til et tidspunkt i fortiden',
                'code' => 'past_time'
            ];
        }

        // Check if new time is available
        $availabilityCheck = $this->isTimeSlotAvailable($booking, $newStartTime);
        if (!$availabilityCheck['available']) {
            return [
                'allowed' => false,
                'reason' => $availabilityCheck['reason'],
                'code' => $availabilityCheck['code']
            ];
        }

        return [
            'allowed' => true,
            'reason' => 'Flytning kan gennemføres',
            'code' => 'allowed',
            'new_start_time' => $newStartTime,
            'new_end_time' => $newStartTime->copy()->addMinutes($booking->duration_minutes)
        ];
    }
}