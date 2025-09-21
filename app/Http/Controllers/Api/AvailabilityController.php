<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BookingService;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class AvailabilityController extends Controller
{
    protected $bookingService;

    public function __construct(BookingService $bookingService)
    {
        $this->bookingService = $bookingService;
    }

    /**
     * Get available time slots for a service and date
     */
    public function timeSlots(Request $request): JsonResponse
    {
        $request->validate([
            'service_id' => 'required|integer|exists:services,id',
            'location_id' => 'required|integer|exists:locations,id',
            'date' => 'required|date|after_or_equal:today',
            'staff_id' => 'nullable|integer|exists:users,id',
        ]);

        try {
            $serviceId = $request->service_id;
            $locationId = $request->location_id;
            $date = Carbon::parse($request->date);
            $staffId = $request->staff_id;

            $timeSlots = $this->bookingService->generateTimeSlots(
                $serviceId,
                $locationId,
                $date,
                $staffId
            );

            $service = Service::find($serviceId);
            $location = Location::find($locationId);

            return response()->json([
                'data' => [
                    'date' => $date->toDateString(),
                    'service' => [
                        'id' => $service->id,
                        'name' => $service->name,
                        'duration_minutes' => $service->duration_minutes,
                        'formatted_duration' => $service->formatted_duration,
                    ],
                    'location' => [
                        'id' => $location->id,
                        'name' => $location->name,
                    ],
                    'time_slots' => $timeSlots,
                    'total_slots' => count($timeSlots),
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get available time slots',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Check if a specific time slot is available
     */
    public function checkAvailability(Request $request): JsonResponse
    {
        $request->validate([
            'service_id' => 'required|integer|exists:services,id',
            'location_id' => 'required|integer|exists:locations,id',
            'start_time' => 'required|date|after:now',
            'end_time' => 'required|date|after:start_time',
            'assigned_staff_id' => 'nullable|integer|exists:users,id',
        ]);

        try {
            $isAvailable = $this->bookingService->checkAvailability($request->validated());

            return response()->json([
                'data' => [
                    'available' => $isAvailable,
                    'start_time' => $request->start_time,
                    'end_time' => $request->end_time,
                    'service_id' => $request->service_id,
                    'location_id' => $request->location_id,
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to check availability',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get availability calendar for a location
     */
    public function calendar(Request $request): JsonResponse
    {
        $request->validate([
            'location_id' => 'required|integer|exists:locations,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'service_id' => 'nullable|integer|exists:services,id',
            'staff_id' => 'nullable|integer|exists:users,id',
        ]);

        try {
            $location = Location::findOrFail($request->location_id);
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);

            // Limit the range to prevent excessive data
            if ($startDate->diffInDays($endDate) > 90) {
                return response()->json([
                    'message' => 'Date range cannot exceed 90 days',
                ], 422);
            }

            $calendar = [];
            $currentDate = $startDate->copy();

            while ($currentDate->lte($endDate)) {
                $dayData = [
                    'date' => $currentDate->toDateString(),
                    'day_of_week' => $currentDate->dayOfWeek,
                    'is_open' => false,
                    'operating_hours' => null,
                    'available_slots' => 0,
                    'total_capacity' => 0,
                ];

                // Check if location is open on this day
                $operatingHours = $location->getOperatingHours($currentDate->dayOfWeek);
                if ($operatingHours) {
                    $dayData['is_open'] = true;
                    $dayData['operating_hours'] = $operatingHours;

                    // If specific service requested, get available slots
                    if ($request->service_id) {
                        $timeSlots = $this->bookingService->generateTimeSlots(
                            $request->service_id,
                            $request->location_id,
                            $currentDate,
                            $request->staff_id
                        );
                        $dayData['available_slots'] = count($timeSlots);
                    }

                    $dayData['total_capacity'] = $location->capacity;
                }

                $calendar[] = $dayData;
                $currentDate->addDay();
            }

            return response()->json([
                'data' => [
                    'location' => [
                        'id' => $location->id,
                        'name' => $location->name,
                    ],
                    'period' => [
                        'start_date' => $startDate->toDateString(),
                        'end_date' => $endDate->toDateString(),
                    ],
                    'calendar' => $calendar,
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get availability calendar',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get next available slot for a service
     */
    public function nextAvailable(Request $request): JsonResponse
    {
        $request->validate([
            'service_id' => 'required|integer|exists:services,id',
            'location_id' => 'required|integer|exists:locations,id',
            'staff_id' => 'nullable|integer|exists:users,id',
            'preferred_date' => 'nullable|date|after_or_equal:today',
            'preferred_time' => 'nullable|date_format:H:i',
        ]);

        try {
            $serviceId = $request->service_id;
            $locationId = $request->location_id;
            $staffId = $request->staff_id;
            $preferredDate = $request->preferred_date ? Carbon::parse($request->preferred_date) : Carbon::today();
            $preferredTime = $request->preferred_time;

            $searchDate = $preferredDate->copy();
            $maxSearchDays = 30; // Limit search to 30 days
            $daysSearched = 0;

            while ($daysSearched < $maxSearchDays) {
                $timeSlots = $this->bookingService->generateTimeSlots(
                    $serviceId,
                    $locationId,
                    $searchDate,
                    $staffId
                );

                if (!empty($timeSlots)) {
                    // If preferred time specified, look for closest match
                    if ($preferredTime && $searchDate->isSameDay($preferredDate)) {
                        $preferredTimeMinutes = Carbon::parse($preferredTime)->hour * 60 + Carbon::parse($preferredTime)->minute;

                        $closestSlot = null;
                        $smallestDiff = PHP_INT_MAX;

                        foreach ($timeSlots as $slot) {
                            $slotTimeMinutes = Carbon::parse($slot['start_time'])->hour * 60 + Carbon::parse($slot['start_time'])->minute;
                            $diff = abs($slotTimeMinutes - $preferredTimeMinutes);

                            if ($diff < $smallestDiff) {
                                $smallestDiff = $diff;
                                $closestSlot = $slot;
                            }
                        }

                        if ($closestSlot) {
                            return response()->json([
                                'data' => [
                                    'available' => true,
                                    'date' => $searchDate->toDateString(),
                                    'slot' => $closestSlot,
                                    'is_preferred_date' => true,
                                    'time_difference_minutes' => $smallestDiff,
                                ],
                            ]);
                        }
                    } else {
                        // Return first available slot
                        return response()->json([
                            'data' => [
                                'available' => true,
                                'date' => $searchDate->toDateString(),
                                'slot' => $timeSlots[0],
                                'is_preferred_date' => $searchDate->isSameDay($preferredDate),
                                'days_from_preferred' => $searchDate->diffInDays($preferredDate),
                            ],
                        ]);
                    }
                }

                $searchDate->addDay();
                $daysSearched++;
            }

            return response()->json([
                'data' => [
                    'available' => false,
                    'message' => 'No available slots found in the next 30 days',
                    'searched_until' => $searchDate->subDay()->toDateString(),
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to find next available slot',
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}