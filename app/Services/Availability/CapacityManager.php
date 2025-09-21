<?php

namespace App\Services\Availability;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Location;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Capacity and conflict management
 * Handles multiple bookings per slot, staff allocation, and booking conflicts
 */
class CapacityManager
{
    protected TimezoneHandler $timezoneHandler;

    public function __construct(TimezoneHandler $timezoneHandler)
    {
        $this->timezoneHandler = $timezoneHandler;
    }

    /**
     * Check if capacity is available for a time slot
     */
    public function isCapacityAvailable(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null,
        ?int $excludeBookingId = null
    ): bool {
        // Get existing bookings that overlap with the requested time
        $overlappingBookings = $this->getOverlappingBookings(
            $location,
            $startTime,
            $endTime,
            $staffId,
            $excludeBookingId
        );

        // Check location capacity
        $locationCapacity = $location->capacity ?? 1;
        $currentLocationBookings = $overlappingBookings->count();

        if ($currentLocationBookings >= $locationCapacity) {
            Log::debug('Location capacity exceeded', [
                'location_id' => $location->id,
                'capacity' => $locationCapacity,
                'current_bookings' => $currentLocationBookings,
                'time_slot' => [$startTime->toISOString(), $endTime->toISOString()]
            ]);
            return false;
        }

        // Check staff availability if specific staff is requested
        if ($staffId) {
            $staffBookings = $overlappingBookings->where('assigned_staff_id', $staffId);
            if ($staffBookings->isNotEmpty()) {
                Log::debug('Staff member already booked', [
                    'staff_id' => $staffId,
                    'existing_bookings' => $staffBookings->count(),
                    'time_slot' => [$startTime->toISOString(), $endTime->toISOString()]
                ]);
                return false;
            }
        }

        return true;
    }

    /**
     * Check capacity from pre-loaded bookings collection
     */
    public function isCapacityAvailableFromBookings(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        Collection $existingBookings,
        ?int $staffId = null,
        ?int $excludeBookingId = null
    ): bool {
        // Filter bookings that overlap with the requested time
        $overlappingBookings = $existingBookings->filter(function ($booking) use ($startTime, $endTime, $excludeBookingId) {
            if ($excludeBookingId && $booking->id === $excludeBookingId) {
                return false;
            }

            $bookingStart = Carbon::parse($booking->start_time);
            $bookingEnd = Carbon::parse($booking->end_time);

            return $this->timesOverlap($startTime, $endTime, $bookingStart, $bookingEnd);
        });

        // Check location capacity
        $locationCapacity = $location->capacity ?? 1;
        if ($overlappingBookings->count() >= $locationCapacity) {
            return false;
        }

        // Check staff availability if specific staff is requested
        if ($staffId) {
            $staffBookings = $overlappingBookings->where('assigned_staff_id', $staffId);
            if ($staffBookings->isNotEmpty()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get available capacity for a time slot
     */
    public function getAvailableCapacity(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null
    ): int {
        $overlappingBookings = $this->getOverlappingBookings($location, $startTime, $endTime, $staffId);
        $locationCapacity = $location->capacity ?? 1;

        return max(0, $locationCapacity - $overlappingBookings->count());
    }

    /**
     * Get capacity utilization for a time period
     */
    public function getCapacityUtilization(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null
    ): array {
        $overlappingBookings = $this->getOverlappingBookings($location, $startTime, $endTime, $staffId);
        $locationCapacity = $location->capacity ?? 1;
        $utilizedCapacity = $overlappingBookings->count();

        return [
            'total_capacity' => $locationCapacity,
            'utilized_capacity' => $utilizedCapacity,
            'available_capacity' => max(0, $locationCapacity - $utilizedCapacity),
            'utilization_percentage' => $locationCapacity > 0 ? round(($utilizedCapacity / $locationCapacity) * 100, 2) : 0,
            'bookings' => $overlappingBookings->map(function ($booking) {
                return [
                    'id' => $booking->id,
                    'start_time' => $booking->start_time,
                    'end_time' => $booking->end_time,
                    'service_name' => $booking->service->name ?? 'Unknown',
                    'customer_name' => $booking->customer->name ?? 'Unknown',
                    'staff_id' => $booking->assigned_staff_id
                ];
            })->toArray()
        ];
    }

    /**
     * Find available staff for a time slot
     */
    public function findAvailableStaff(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?Service $service = null
    ): Collection {
        // Get all staff assigned to this location
        $locationStaff = User::whereHas('locations', function ($query) use ($location) {
            $query->where('location_id', $location->id);
        })->where('is_active', true);

        // Filter by service skills if service is specified
        if ($service && $service->required_skills) {
            $locationStaff->whereJsonContains('skills', $service->required_skills);
        }

        $staff = $locationStaff->get();

        // Filter out staff who are already booked
        $availableStaff = $staff->filter(function ($staffMember) use ($location, $startTime, $endTime) {
            return $this->isCapacityAvailable($location, $startTime, $endTime, $staffMember->id);
        });

        return $availableStaff;
    }

    /**
     * Calculate optimal staff allocation for multiple bookings
     */
    public function calculateOptimalStaffAllocation(
        Location $location,
        array $bookingRequests
    ): array {
        $allocations = [];
        $staffWorkload = [];

        // Sort booking requests by priority/preference
        usort($bookingRequests, function ($a, $b) {
            $priorityA = $a['priority'] ?? 0;
            $priorityB = $b['priority'] ?? 0;
            return $priorityB <=> $priorityA;
        });

        foreach ($bookingRequests as $request) {
            $startTime = Carbon::parse($request['start_time']);
            $endTime = Carbon::parse($request['end_time']);
            $serviceId = $request['service_id'] ?? null;

            $service = $serviceId ? Service::find($serviceId) : null;
            $availableStaff = $this->findAvailableStaff($location, $startTime, $endTime, $service);

            if ($availableStaff->isEmpty()) {
                $allocations[] = [
                    'booking_request' => $request,
                    'allocated_staff' => null,
                    'status' => 'no_staff_available'
                ];
                continue;
            }

            // Choose staff member with least workload
            $selectedStaff = $this->selectLeastBusyStaff($availableStaff, $staffWorkload);

            $allocations[] = [
                'booking_request' => $request,
                'allocated_staff' => $selectedStaff,
                'status' => 'allocated'
            ];

            // Update staff workload tracking
            if (!isset($staffWorkload[$selectedStaff->id])) {
                $staffWorkload[$selectedStaff->id] = 0;
            }
            $staffWorkload[$selectedStaff->id] += $startTime->diffInMinutes($endTime);
        }

        return $allocations;
    }

    /**
     * Check if two time periods overlap
     */
    public function timesOverlap(Carbon $start1, Carbon $end1, Carbon $start2, Carbon $end2): bool
    {
        return $start1->lt($end2) && $end1->gt($start2);
    }

    /**
     * Get buffer time between consecutive bookings
     */
    public function calculateBufferTime(Service $service1, Service $service2): int
    {
        $buffer1 = $service1->buffer_time_minutes ?? 0;
        $preparation2 = $service2->preparation_time_minutes ?? 0;

        // Use the maximum of service buffer and next service preparation time
        $calculatedBuffer = max($buffer1, $preparation2);

        // Minimum 5 minutes between any bookings
        return max(5, $calculatedBuffer);
    }

    /**
     * Validate booking against capacity constraints
     */
    public function validateBookingCapacity(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null,
        ?Service $service = null
    ): array {
        $errors = [];

        // Check basic capacity
        if (!$this->isCapacityAvailable($location, $startTime, $endTime, $staffId)) {
            $errors[] = 'No capacity available for the requested time slot';
        }

        // Check staff qualifications
        if ($staffId && $service && $service->required_skills) {
            $staff = User::find($staffId);
            if ($staff && !$this->staffHasRequiredSkills($staff, $service->required_skills)) {
                $errors[] = 'Selected staff member does not have required skills for this service';
            }
        }

        // Check service-specific constraints
        if ($service) {
            $serviceConstraints = $this->validateServiceConstraints($location, $startTime, $endTime, $service);
            $errors = array_merge($errors, $serviceConstraints);
        }

        return [
            'is_valid' => empty($errors),
            'errors' => $errors,
            'capacity_info' => $this->getCapacityUtilization($location, $startTime, $endTime, $staffId)
        ];
    }

    /**
     * Get overlapping bookings for a time slot
     */
    protected function getOverlappingBookings(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        ?int $staffId = null,
        ?int $excludeBookingId = null
    ): Collection {
        $query = Booking::where('location_id', $location->id)
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW])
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

        return $query->get();
    }

    /**
     * Select staff member with least workload
     */
    protected function selectLeastBusyStaff(Collection $availableStaff, array $staffWorkload): User
    {
        return $availableStaff->sortBy(function ($staff) use ($staffWorkload) {
            return $staffWorkload[$staff->id] ?? 0;
        })->first();
    }

    /**
     * Check if staff has required skills
     */
    protected function staffHasRequiredSkills(User $staff, array $requiredSkills): bool
    {
        $staffSkills = $staff->skills ?? [];

        foreach ($requiredSkills as $skill) {
            if (!in_array($skill, $staffSkills)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate service-specific constraints
     */
    protected function validateServiceConstraints(
        Location $location,
        Carbon $startTime,
        Carbon $endTime,
        Service $service
    ): array {
        $errors = [];

        // Check if service requires consultation
        if ($service->requires_consultation) {
            // Add logic for consultation requirements
            // This might involve checking if customer has had consultation
        }

        // Check service duration constraints
        $requestedDuration = $startTime->diffInMinutes($endTime);
        if ($requestedDuration !== $service->duration_minutes) {
            $errors[] = "Service duration must be exactly {$service->duration_minutes} minutes";
        }

        // Check advance booking requirements
        $now = $this->timezoneHandler->now();
        $minAdvanceHours = $service->advance_booking_hours ?? 2;
        if ($startTime->diffInHours($now) < $minAdvanceHours) {
            $errors[] = "Service requires at least {$minAdvanceHours} hours advance booking";
        }

        return $errors;
    }

    /**
     * Get capacity statistics for reporting
     */
    public function getCapacityStats(
        Location $location,
        Carbon $startDate,
        Carbon $endDate
    ): array {
        $bookings = Booking::where('location_id', $location->id)
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->get();

        $totalCapacity = $location->capacity * $startDate->diffInDays($endDate) * 8; // Assuming 8 hours per day
        $utilizedSlots = $bookings->count();
        $utilizationRate = $totalCapacity > 0 ? ($utilizedSlots / $totalCapacity) * 100 : 0;

        return [
            'location_id' => $location->id,
            'period' => [$startDate->toDateString(), $endDate->toDateString()],
            'total_capacity_slots' => $totalCapacity,
            'utilized_slots' => $utilizedSlots,
            'utilization_rate' => round($utilizationRate, 2),
            'peak_hours' => $this->calculatePeakHours($bookings),
            'average_bookings_per_day' => round($utilizedSlots / max(1, $startDate->diffInDays($endDate)), 2)
        ];
    }

    /**
     * Calculate peak booking hours
     */
    protected function calculatePeakHours(Collection $bookings): array
    {
        $hourCounts = [];

        foreach ($bookings as $booking) {
            $hour = Carbon::parse($booking->start_time)->hour;
            $hourCounts[$hour] = ($hourCounts[$hour] ?? 0) + 1;
        }

        arsort($hourCounts);

        return array_slice($hourCounts, 0, 3, true);
    }
}