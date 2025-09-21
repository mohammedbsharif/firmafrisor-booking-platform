<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use App\Models\Tenant\Customer;
use App\Models\Tenant\User;
use App\Models\Tenant\BlackoutDate;
use App\Models\Tenant\AvailabilityRule;
use App\Events\Booking\BookingCreated;
use App\Events\Booking\BookingRescheduled;
use App\Events\Booking\BookingCancelled;
use App\Events\Booking\BookingCompleted;
use App\Events\Booking\BookingConfirmed;
use App\Exceptions\BookingException;
use App\Exceptions\BusinessRuleException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class BookingService
{
    protected $availabilityService;
    protected $paymentService;
    protected $calendarService;

    // Business rule constants
    const MIN_ADVANCE_HOURS = 2;
    const MAX_ADVANCE_DAYS = 60;
    const MAX_RESCHEDULES = 2;
    const DEFAULT_CANCELLATION_HOURS = 24;

    public function __construct()
    {
        // Services will be injected when available
    }

    /**
     * Create a new booking with comprehensive validation
     */
    public function createBooking(array $data): Booking
    {
        Log::info('Creating booking', ['data' => $data]);

        return DB::transaction(function () use ($data) {
            // Validate business rules
            $this->validateBookingData($data);

            // Check availability
            $this->validateAvailability($data);

            // Calculate pricing
            $pricing = $this->calculatePricing($data);

            // Create booking
            $booking = $this->createBookingRecord($data, $pricing);

            // Handle payment if required
            if ($data['payment_required'] ?? false) {
                $this->processPayment($booking, $data['payment_data'] ?? []);
            }

            // Fire event
            event(new BookingCreated($booking));

            Log::info('Booking created successfully', ['booking_id' => $booking->id]);

            return $booking->load(['customer', 'service', 'location', 'assignedStaff']);
        });
    }

    /**
     * Reschedule an existing booking
     */
    public function rescheduleBooking(Booking $booking, array $newData): Booking
    {
        Log::info('Rescheduling booking', ['booking_id' => $booking->id, 'new_data' => $newData]);

        if (!$booking->canBeRescheduled()) {
            throw new BusinessRuleException('Booking cannot be rescheduled at this time.');
        }

        if ($booking->reschedule_count >= self::MAX_RESCHEDULES) {
            throw new BusinessRuleException('Maximum number of reschedules exceeded.');
        }

        return DB::transaction(function () use ($booking, $newData) {
            $originalData = [
                'start_time' => $booking->start_time,
                'end_time' => $booking->end_time,
                'service_id' => $booking->service_id,
                'location_id' => $booking->location_id,
            ];

            // Validate new time slot
            $this->validateRescheduleData($booking, $newData);
            $this->validateAvailability($newData);

            // Update booking
            $booking->update([
                'start_time' => $newData['start_time'],
                'end_time' => $newData['end_time'],
                'service_id' => $newData['service_id'] ?? $booking->service_id,
                'location_id' => $newData['location_id'] ?? $booking->location_id,
                'reschedule_count' => $booking->reschedule_count + 1,
                'status' => Booking::STATUS_CONFIRMED,
            ]);

            // Fire event
            event(new BookingRescheduled($booking, $originalData));

            Log::info('Booking rescheduled successfully', ['booking_id' => $booking->id]);

            return $booking->load(['customer', 'service', 'location', 'assignedStaff']);
        });
    }

    /**
     * Cancel a booking with policy enforcement
     */
    public function cancelBooking(Booking $booking, string $reason = null, ?int $cancelledBy = null, bool $forceCancel = false): bool
    {
        Log::info('Cancelling booking', ['booking_id' => $booking->id, 'reason' => $reason]);

        if (!$forceCancel && !$booking->canBeCancelled()) {
            $cancellationHours = $booking->service->cancellation_hours ?? self::DEFAULT_CANCELLATION_HOURS;
            throw new BusinessRuleException("Booking cannot be cancelled less than {$cancellationHours} hours before the appointment.");
        }

        return DB::transaction(function () use ($booking, $reason, $cancelledBy) {
            $booking->cancel($reason, $cancelledBy);

            // Process refund if applicable
            if ($booking->payment_status === Booking::PAYMENT_STATUS_PAID) {
                $this->processRefund($booking);
            }

            // Fire event
            event(new BookingCancelled($booking));

            Log::info('Booking cancelled successfully', ['booking_id' => $booking->id]);

            return true;
        });
    }

    /**
     * Mark booking as completed
     */
    public function completeBooking(Booking $booking, array $completionData = []): bool
    {
        Log::info('Completing booking', ['booking_id' => $booking->id]);

        if (!in_array($booking->status, [Booking::STATUS_CONFIRMED, Booking::STATUS_CHECKED_IN, Booking::STATUS_IN_PROGRESS])) {
            throw new BusinessRuleException('Booking cannot be completed in its current status.');
        }

        return DB::transaction(function () use ($booking, $completionData) {
            $booking->update([
                'status' => Booking::STATUS_COMPLETED,
                'service_completed_at' => now(),
                'actual_duration_minutes' => $completionData['actual_duration'] ?? $booking->duration_minutes,
                'staff_notes' => $completionData['staff_notes'] ?? $booking->staff_notes,
                'service_notes' => $completionData['service_notes'] ?? $booking->service_notes,
            ]);

            // Update statistics
            $booking->customer->updateBookingStats($booking->total_amount);
            $booking->service->updateBookingStats();

            // Fire event
            event(new BookingCompleted($booking));

            Log::info('Booking completed successfully', ['booking_id' => $booking->id]);

            return true;
        });
    }

    /**
     * Check availability for a given time slot
     */
    public function checkAvailability(array $data): bool
    {
        try {
            $this->validateAvailability($data);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Generate available time slots for a service and date
     */
    public function generateTimeSlots(int $serviceId, int $locationId, Carbon $date, ?int $staffId = null): array
    {
        $service = Service::findOrFail($serviceId);
        $location = Location::findOrFail($locationId);

        if (!$service->is_active || !$location->is_active) {
            return [];
        }

        // Check if date is within booking window
        $minDate = now()->addHours(self::MIN_ADVANCE_HOURS);
        $maxDate = now()->addDays(self::MAX_ADVANCE_DAYS);

        if ($date->isBefore($minDate) || $date->isAfter($maxDate)) {
            return [];
        }

        // Check for blackout dates
        if ($this->isBlackoutDate($date, $locationId)) {
            return [];
        }

        // Get operating hours for the day
        $dayOfWeek = $date->dayOfWeek; // 0 = Sunday, 6 = Saturday
        $operatingHours = $location->getOperatingHours($dayOfWeek);

        if (!$operatingHours) {
            return [];
        }

        // Generate slots
        $slots = [];
        $startTime = Carbon::parse($date->format('Y-m-d') . ' ' . $operatingHours['open']);
        $endTime = Carbon::parse($date->format('Y-m-d') . ' ' . $operatingHours['close']);
        $slotDuration = $service->total_duration; // includes buffer time

        while ($startTime->clone()->addMinutes($service->duration_minutes)->lte($endTime)) {
            $slotEndTime = $startTime->clone()->addMinutes($service->duration_minutes);

            // Check if this slot is available
            if ($this->isTimeSlotAvailable($startTime, $slotEndTime, $serviceId, $locationId, $staffId)) {
                $slots[] = [
                    'start_time' => $startTime->format('H:i'),
                    'end_time' => $slotEndTime->format('H:i'),
                    'start_datetime' => $startTime->toISOString(),
                    'end_datetime' => $slotEndTime->toISOString(),
                    'available' => true,
                ];
            }

            $startTime->addMinutes($slotDuration);
        }

        return $slots;
    }

    /**
     * Get booking statistics for reporting
     */
    public function getBookingStats(Carbon $startDate, Carbon $endDate, array $filters = []): array
    {
        $query = Booking::whereBetween('start_time', [$startDate, $endDate]);

        // Apply filters
        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }
        if (isset($filters['service_id'])) {
            $query->where('service_id', $filters['service_id']);
        }
        if (isset($filters['staff_id'])) {
            $query->where('assigned_staff_id', $filters['staff_id']);
        }

        $bookings = $query->get();

        return [
            'total_bookings' => $bookings->count(),
            'confirmed_bookings' => $bookings->where('status', Booking::STATUS_CONFIRMED)->count(),
            'completed_bookings' => $bookings->where('status', Booking::STATUS_COMPLETED)->count(),
            'cancelled_bookings' => $bookings->where('status', Booking::STATUS_CANCELLED)->count(),
            'no_show_bookings' => $bookings->where('status', Booking::STATUS_NO_SHOW)->count(),
            'total_revenue' => $bookings->where('payment_status', Booking::PAYMENT_STATUS_PAID)->sum('total_amount'),
            'average_booking_value' => $bookings->where('payment_status', Booking::PAYMENT_STATUS_PAID)->avg('total_amount'),
            'cancellation_rate' => $bookings->count() > 0 ? ($bookings->where('status', Booking::STATUS_CANCELLED)->count() / $bookings->count()) * 100 : 0,
            'no_show_rate' => $bookings->count() > 0 ? ($bookings->where('status', Booking::STATUS_NO_SHOW)->count() / $bookings->count()) * 100 : 0,
        ];
    }

    /**
     * Get upcoming bookings for reminders
     */
    public function getBookingsNeedingReminders(int $hoursAhead = 24): Collection
    {
        return Booking::needsReminder($hoursAhead)
            ->with(['customer', 'service', 'location'])
            ->get();
    }

    /**
     * Validate booking data against business rules
     */
    protected function validateBookingData(array $data): void
    {
        // Validate required fields
        $required = ['customer_id', 'service_id', 'location_id', 'start_time', 'end_time'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new BookingException("Field {$field} is required.");
            }
        }

        // Validate models exist
        $customer = Customer::find($data['customer_id']);
        if (!$customer) {
            throw new BookingException('Customer not found.');
        }

        $service = Service::find($data['service_id']);
        if (!$service || !$service->is_active) {
            throw new BookingException('Service not found or inactive.');
        }

        $location = Location::find($data['location_id']);
        if (!$location || !$location->is_active) {
            throw new BookingException('Location not found or inactive.');
        }

        // Validate time constraints
        $startTime = Carbon::parse($data['start_time']);
        $endTime = Carbon::parse($data['end_time']);

        if ($startTime->isPast()) {
            throw new BusinessRuleException('Cannot book appointments in the past.');
        }

        if ($startTime->diffInHours(now()) < self::MIN_ADVANCE_HOURS) {
            throw new BusinessRuleException('Minimum advance booking time is ' . self::MIN_ADVANCE_HOURS . ' hours.');
        }

        if ($startTime->diffInDays(now()) > self::MAX_ADVANCE_DAYS) {
            throw new BusinessRuleException('Maximum advance booking is ' . self::MAX_ADVANCE_DAYS . ' days.');
        }

        if ($startTime->gte($endTime)) {
            throw new BookingException('Start time must be before end time.');
        }

        // Validate service duration
        $expectedDuration = $service->duration_minutes;
        $actualDuration = $startTime->diffInMinutes($endTime);

        if ($actualDuration !== $expectedDuration) {
            throw new BookingException("Booking duration must be {$expectedDuration} minutes for this service.");
        }

        // Check if online booking is allowed
        if (($data['booking_source'] ?? 'online') === 'online' && !$service->online_booking_enabled) {
            throw new BusinessRuleException('Online booking is not enabled for this service.');
        }
    }

    /**
     * Validate availability for the requested time slot
     */
    protected function validateAvailability(array $data): void
    {
        $startTime = Carbon::parse($data['start_time']);
        $endTime = Carbon::parse($data['end_time']);
        $serviceId = $data['service_id'];
        $locationId = $data['location_id'];
        $staffId = $data['assigned_staff_id'] ?? null;

        // Check blackout dates
        if ($this->isBlackoutDate($startTime, $locationId)) {
            throw new BusinessRuleException('Selected date is not available for bookings.');
        }

        // Check location operating hours
        if (!$this->isWithinOperatingHours($startTime, $endTime, $locationId)) {
            throw new BusinessRuleException('Selected time is outside operating hours.');
        }

        // Check for booking conflicts
        if ($this->hasBookingConflict($startTime, $endTime, $locationId, $staffId)) {
            throw new BusinessRuleException('Selected time slot is already booked.');
        }

        // Check location capacity
        if (!$this->hasCapacity($startTime, $endTime, $locationId)) {
            throw new BusinessRuleException('Location is at full capacity for the selected time.');
        }
    }

    /**
     * Check if a date is a blackout date
     */
    protected function isBlackoutDate(Carbon $date, int $locationId): bool
    {
        return BlackoutDate::where('location_id', $locationId)
            ->where('start_date', '<=', $date->format('Y-m-d'))
            ->where('end_date', '>=', $date->format('Y-m-d'))
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Check if booking is within operating hours
     */
    protected function isWithinOperatingHours(Carbon $startTime, Carbon $endTime, int $locationId): bool
    {
        $location = Location::find($locationId);
        if (!$location) {
            return false;
        }

        $dayOfWeek = $startTime->dayOfWeek;
        $operatingHours = $location->getOperatingHours($dayOfWeek);

        if (!$operatingHours) {
            return false;
        }

        $openTime = Carbon::parse($startTime->format('Y-m-d') . ' ' . $operatingHours['open']);
        $closeTime = Carbon::parse($startTime->format('Y-m-d') . ' ' . $operatingHours['close']);

        return $startTime->gte($openTime) && $endTime->lte($closeTime);
    }

    /**
     * Check for booking conflicts
     */
    protected function hasBookingConflict(Carbon $startTime, Carbon $endTime, int $locationId, ?int $staffId = null): bool
    {
        $query = Booking::where('location_id', $locationId)
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->where(function ($q) use ($startTime, $endTime) {
                $q->where(function ($subQ) use ($startTime, $endTime) {
                    $subQ->where('start_time', '<', $endTime)
                         ->where('end_time', '>', $startTime);
                });
            });

        if ($staffId) {
            $query->where('assigned_staff_id', $staffId);
        }

        return $query->exists();
    }

    /**
     * Check if location has capacity
     */
    protected function hasCapacity(Carbon $startTime, Carbon $endTime, int $locationId): bool
    {
        $location = Location::find($locationId);
        if (!$location) {
            return false;
        }

        $currentBookings = Booking::where('location_id', $locationId)
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->where(function ($q) use ($startTime, $endTime) {
                $q->where(function ($subQ) use ($startTime, $endTime) {
                    $subQ->where('start_time', '<', $endTime)
                         ->where('end_time', '>', $startTime);
                });
            })
            ->count();

        return $currentBookings < $location->capacity;
    }

    /**
     * Check if a time slot is available
     */
    protected function isTimeSlotAvailable(Carbon $startTime, Carbon $endTime, int $serviceId, int $locationId, ?int $staffId = null): bool
    {
        return !$this->hasBookingConflict($startTime, $endTime, $locationId, $staffId) &&
               $this->hasCapacity($startTime, $endTime, $locationId);
    }

    /**
     * Calculate pricing for the booking
     */
    protected function calculatePricing(array $data): array
    {
        $service = Service::find($data['service_id']);
        $customer = Customer::find($data['customer_id']);

        $basePrice = $service->getPriceForBooking($customer, $data['start_time']);
        $additionalCharges = $data['additional_charges'] ?? 0;
        $discountAmount = $data['discount_amount'] ?? 0;

        $total = $basePrice + $additionalCharges - $discountAmount;

        return [
            'service_price' => $basePrice,
            'additional_charges' => $additionalCharges,
            'discount_amount' => $discountAmount,
            'total_amount' => max(0, $total), // Ensure non-negative
        ];
    }

    /**
     * Create the booking record
     */
    protected function createBookingRecord(array $data, array $pricing): Booking
    {
        $service = Service::find($data['service_id']);

        return Booking::create([
            'customer_id' => $data['customer_id'],
            'service_id' => $data['service_id'],
            'location_id' => $data['location_id'],
            'assigned_staff_id' => $data['assigned_staff_id'] ?? null,
            'created_by_user_id' => $data['created_by_user_id'] ?? null,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'timezone' => $data['timezone'] ?? config('app.timezone'),
            'duration_minutes' => $service->duration_minutes,
            'service_price' => $pricing['service_price'],
            'additional_charges' => $pricing['additional_charges'],
            'discount_amount' => $pricing['discount_amount'],
            'total_amount' => $pricing['total_amount'],
            'status' => Booking::STATUS_PENDING,
            'payment_status' => Booking::PAYMENT_STATUS_PENDING,
            'customer_notes' => $data['customer_notes'] ?? null,
            'staff_notes' => $data['staff_notes'] ?? null,
            'booking_source' => $data['booking_source'] ?? Booking::SOURCE_ONLINE,
            'booking_channel' => $data['booking_channel'] ?? 'web',
            'requires_consultation' => $service->requires_consultation,
            'is_first_visit' => $data['is_first_visit'] ?? false,
            'vip_treatment' => $data['vip_treatment'] ?? false,
        ]);
    }

    /**
     * Validate reschedule data
     */
    protected function validateRescheduleData(Booking $booking, array $newData): void
    {
        $required = ['start_time', 'end_time'];
        foreach ($required as $field) {
            if (empty($newData[$field])) {
                throw new BookingException("Field {$field} is required for rescheduling.");
            }
        }

        $newStartTime = Carbon::parse($newData['start_time']);
        $newEndTime = Carbon::parse($newData['end_time']);

        if ($newStartTime->isPast()) {
            throw new BusinessRuleException('Cannot reschedule to a time in the past.');
        }

        if ($newStartTime->diffInHours(now()) < self::MIN_ADVANCE_HOURS) {
            throw new BusinessRuleException('Minimum advance booking time is ' . self::MIN_ADVANCE_HOURS . ' hours.');
        }
    }

    /**
     * Process payment for booking
     */
    protected function processPayment(Booking $booking, array $paymentData): void
    {
        // This will be implemented when payment service is available
        Log::info('Payment processing placeholder', ['booking_id' => $booking->id]);
    }

    /**
     * Process refund for cancelled booking
     */
    protected function processRefund(Booking $booking): void
    {
        // This will be implemented when payment service is available
        Log::info('Refund processing placeholder', ['booking_id' => $booking->id]);
    }
}