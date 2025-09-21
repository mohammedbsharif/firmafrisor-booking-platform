<?php

namespace App\Domain\Availability\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use App\Domain\Availability\DTOs\TimeSlot;

/**
 * High-performance availability calculation engine
 * Optimized for P95 < 300ms and slot generation < 1s
 */
class AvailabilityService
{
    private const CACHE_TTL = 300; // 5 minutes
    private const MAX_DAYS_AHEAD = 90;

    /**
     * Get available time slots for a service
     */
    public function getAvailableSlots(
        int $tenantId,
        int $serviceId,
        int $locationId,
        Carbon $date,
        ?int $staffId = null
    ): Collection {
        $cacheKey = "availability:{$tenantId}:{$serviceId}:{$locationId}:{$date->format('Y-m-d')}:{$staffId}";

        return cache()->remember($cacheKey, self::CACHE_TTL, function () use (
            $tenantId, $serviceId, $locationId, $date, $staffId
        ) {
            return $this->calculateAvailableSlots($tenantId, $serviceId, $locationId, $date, $staffId);
        });
    }

    /**
     * Calculate available slots (core algorithm)
     */
    private function calculateAvailableSlots(
        int $tenantId,
        int $serviceId,
        int $locationId,
        Carbon $date,
        ?int $staffId = null
    ): Collection {
        // 1. Get service details
        $service = $this->getServiceDetails($serviceId);

        // 2. Get available staff for this service/location
        $availableStaff = $this->getAvailableStaff($tenantId, $serviceId, $locationId, $staffId);

        if ($availableStaff->isEmpty()) {
            return collect([]);
        }

        // 3. Get availability rules for date
        $availabilityRules = $this->getAvailabilityRules($availableStaff->pluck('id'), $date);

        // 4. Get blackout periods
        $blackouts = $this->getBlackoutPeriods($tenantId, $availableStaff->pluck('id'), $locationId, $date);

        // 5. Get existing bookings
        $existingBookings = $this->getExistingBookings($availableStaff->pluck('id'), $date);

        // 6. Calculate time slots
        return $this->generateTimeSlots(
            $availabilityRules,
            $blackouts,
            $existingBookings,
            $service,
            $date
        );
    }

    /**
     * Get service details with caching
     */
    private function getServiceDetails(int $serviceId): object
    {
        return cache()->remember("service:{$serviceId}", 1800, function () use ($serviceId) {
            return \App\Domain\Location\Models\Service::findOrFail($serviceId);
        });
    }

    /**
     * Get staff available for service at location
     */
    private function getAvailableStaff(int $tenantId, int $serviceId, int $locationId, ?int $staffId): Collection
    {
        $query = \App\Domain\Staff\Models\Staff::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereHas('locations', function ($q) use ($locationId) {
                $q->where('location_id', $locationId);
            })
            ->whereHas('services', function ($q) use ($serviceId) {
                $q->where('service_id', $serviceId);
            });

        if ($staffId) {
            $query->where('id', $staffId);
        }

        return $query->get();
    }

    /**
     * Get availability rules for staff on specific date
     */
    private function getAvailabilityRules(Collection $staffIds, Carbon $date): Collection
    {
        return \App\Domain\Availability\Models\AvailabilityRule::whereIn('staff_id', $staffIds)
            ->where('day_of_week', $date->dayOfWeek)
            ->where('effective_from', '<=', $date->format('Y-m-d'))
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_until')
                  ->orWhere('effective_until', '>=', $date->format('Y-m-d'));
            })
            ->where('is_active', true)
            ->get();
    }

    /**
     * Get blackout periods affecting the date
     */
    private function getBlackoutPeriods(int $tenantId, Collection $staffIds, int $locationId, Carbon $date): Collection
    {
        return \App\Domain\Availability\Models\BlackoutDate::where('tenant_id', $tenantId)
            ->where(function ($q) use ($staffIds) {
                $q->whereNull('staff_id')
                  ->orWhereIn('staff_id', $staffIds);
            })
            ->where(function ($q) use ($locationId) {
                $q->whereNull('location_id')
                  ->orWhere('location_id', $locationId);
            })
            ->where('start_date', '<=', $date->format('Y-m-d'))
            ->where('end_date', '>=', $date->format('Y-m-d'))
            ->get();
    }

    /**
     * Get existing bookings for the date
     */
    private function getExistingBookings(Collection $staffIds, Carbon $date): Collection
    {
        $startOfDay = $date->copy()->startOfDay();
        $endOfDay = $date->copy()->endOfDay();

        return \App\Domain\Booking\Models\Booking::whereIn('staff_id', $staffIds)
            ->where('status', 'confirmed')
            ->whereBetween('scheduled_at', [$startOfDay, $endOfDay])
            ->get();
    }

    /**
     * Generate available time slots (optimized algorithm)
     */
    private function generateTimeSlots(
        Collection $availabilityRules,
        Collection $blackouts,
        Collection $existingBookings,
        object $service,
        Carbon $date
    ): Collection {
        $slots = collect([]);

        foreach ($availabilityRules as $rule) {
            $staffSlots = $this->generateSlotsForStaff(
                $rule,
                $blackouts->where('staff_id', $rule->staff_id)->merge($blackouts->whereNull('staff_id')),
                $existingBookings->where('staff_id', $rule->staff_id),
                $service,
                $date
            );

            $slots = $slots->merge($staffSlots);
        }

        return $slots->sortBy('start_time')->values();
    }

    /**
     * Generate slots for individual staff member
     */
    private function generateSlotsForStaff(
        object $rule,
        Collection $blackouts,
        Collection $bookings,
        object $service,
        Carbon $date
    ): Collection {
        $slots = collect([]);

        // Create working periods from availability rule
        $workingPeriods = $this->createWorkingPeriods($rule, $blackouts, $date);

        foreach ($workingPeriods as $period) {
            $periodSlots = $this->generateSlotsInPeriod(
                $period['start'],
                $period['end'],
                $bookings,
                $service,
                $rule->staff_id,
                $rule->max_concurrent_bookings
            );

            $slots = $slots->merge($periodSlots);
        }

        return $slots;
    }

    /**
     * Create working periods excluding blackouts
     */
    private function createWorkingPeriods(object $rule, Collection $blackouts, Carbon $date): array
    {
        $workStart = $date->copy()->setTimeFromTimeString($rule->start_time);
        $workEnd = $date->copy()->setTimeFromTimeString($rule->end_time);

        $periods = [['start' => $workStart, 'end' => $workEnd]];

        // Remove blackout periods
        foreach ($blackouts as $blackout) {
            if ($blackout->start_time && $blackout->end_time) {
                $blackoutStart = $date->copy()->setTimeFromTimeString($blackout->start_time);
                $blackoutEnd = $date->copy()->setTimeFromTimeString($blackout->end_time);

                $periods = $this->subtractPeriod($periods, $blackoutStart, $blackoutEnd);
            } else {
                // All-day blackout
                return [];
            }
        }

        return $periods;
    }

    /**
     * Subtract blackout period from working periods
     */
    private function subtractPeriod(array $periods, Carbon $blackoutStart, Carbon $blackoutEnd): array
    {
        $newPeriods = [];

        foreach ($periods as $period) {
            $start = $period['start'];
            $end = $period['end'];

            // No overlap
            if ($blackoutEnd <= $start || $blackoutStart >= $end) {
                $newPeriods[] = $period;
                continue;
            }

            // Partial overlap - before blackout
            if ($start < $blackoutStart) {
                $newPeriods[] = [
                    'start' => $start,
                    'end' => $blackoutStart
                ];
            }

            // Partial overlap - after blackout
            if ($end > $blackoutEnd) {
                $newPeriods[] = [
                    'start' => $blackoutEnd,
                    'end' => $end
                ];
            }
        }

        return $newPeriods;
    }

    /**
     * Generate time slots within a working period
     */
    private function generateSlotsInPeriod(
        Carbon $periodStart,
        Carbon $periodEnd,
        Collection $bookings,
        object $service,
        int $staffId,
        int $maxConcurrent
    ): Collection {
        $slots = collect([]);
        $slotDuration = $service->duration_minutes;
        $bufferTime = $service->buffer_minutes ?? 15;
        $totalSlotTime = $slotDuration + $bufferTime;

        $current = $periodStart->copy();

        while ($current->copy()->addMinutes($slotDuration) <= $periodEnd) {
            $slotEnd = $current->copy()->addMinutes($slotDuration);

            // Check if slot conflicts with existing bookings
            $conflictingBookings = $bookings->filter(function ($booking) use ($current, $slotEnd) {
                $bookingStart = Carbon::parse($booking->scheduled_at);
                $bookingEnd = $bookingStart->copy()->addMinutes($booking->duration_minutes);

                return !($slotEnd <= $bookingStart || $current >= $bookingEnd);
            });

            // Check if we can accommodate this booking (considering concurrent capacity)
            if ($conflictingBookings->count() < $maxConcurrent) {
                $slots->push(new TimeSlot([
                    'staff_id' => $staffId,
                    'start_time' => $current->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                    'datetime' => $current->copy(),
                    'available_capacity' => $maxConcurrent - $conflictingBookings->count()
                ]));
            }

            $current->addMinutes($totalSlotTime);
        }

        return $slots;
    }

    /**
     * Bulk availability check for calendar view
     */
    public function getBulkAvailability(
        int $tenantId,
        int $serviceId,
        int $locationId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $staffId = null
    ): array {
        $availability = [];
        $period = CarbonPeriod::create($startDate, $endDate);

        foreach ($period as $date) {
            $slots = $this->getAvailableSlots($tenantId, $serviceId, $locationId, $date, $staffId);

            $availability[$date->format('Y-m-d')] = [
                'date' => $date->format('Y-m-d'),
                'available_slots' => $slots->count(),
                'first_available' => $slots->first()?->start_time,
                'last_available' => $slots->last()?->start_time
            ];
        }

        return $availability;
    }
}

namespace App\Domain\Booking\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Domain\Booking\Events\BookingCreated;
use App\Domain\Booking\Events\BookingCancelled;
use App\Domain\Booking\Events\BookingRescheduled;

/**
 * Core booking management service
 */
class BookingService
{
    private AvailabilityService $availabilityService;
    private ActionTokenService $tokenService;

    public function __construct(
        AvailabilityService $availabilityService,
        ActionTokenService $tokenService
    ) {
        $this->availabilityService = $availabilityService;
        $this->tokenService = $tokenService;
    }

    /**
     * Create new booking with validation
     */
    public function createBooking(array $data): object
    {
        return DB::transaction(function () use ($data) {
            // 1. Validate availability
            $this->validateBookingAvailability($data);

            // 2. Find or create customer
            $customer = $this->findOrCreateCustomer($data);

            // 3. Create booking
            $booking = $this->createBookingRecord($data, $customer->id);

            // 4. Generate action tokens
            $this->generateActionTokens($booking);

            // 5. Schedule reminders
            $this->scheduleReminders($booking);

            // 6. Fire event
            event(new BookingCreated($booking));

            return $booking;
        });
    }

    /**
     * Validate that the requested slot is still available
     */
    private function validateBookingAvailability(array $data): void
    {
        $requestedDateTime = Carbon::parse($data['scheduled_at']);
        $availableSlots = $this->availabilityService->getAvailableSlots(
            $data['tenant_id'],
            $data['service_id'],
            $data['location_id'],
            $requestedDateTime,
            $data['staff_id'] ?? null
        );

        $requestedTime = $requestedDateTime->format('H:i');
        $isAvailable = $availableSlots->contains(function ($slot) use ($requestedTime, $data) {
            return $slot->start_time === $requestedTime &&
                   $slot->staff_id === $data['staff_id'];
        });

        if (!$isAvailable) {
            throw new \App\Exceptions\BookingConflictException(
                'The requested time slot is no longer available'
            );
        }
    }

    /**
     * Find existing customer or create new one
     */
    private function findOrCreateCustomer(array $data): object
    {
        $emailHash = app(EncryptionService::class)->hash($data['customer_email']);

        $customer = \App\Domain\Customer\Models\Customer::where([
            'tenant_id' => $data['tenant_id'],
            'email_hash' => $emailHash
        ])->first();

        if (!$customer) {
            $encryption = app(EncryptionService::class);

            $customer = \App\Domain\Customer\Models\Customer::create([
                'tenant_id' => $data['tenant_id'],
                'uuid' => \Str::uuid(),
                'email_encrypted' => $encryption->encrypt($data['customer_email'], $data['tenant_id']),
                'email_hash' => $emailHash,
                'name_encrypted' => $encryption->encrypt($data['customer_name'], $data['tenant_id']),
                'phone_encrypted' => isset($data['customer_phone'])
                    ? $encryption->encrypt($data['customer_phone'], $data['tenant_id'])
                    : null
            ]);
        }

        return $customer;
    }

    /**
     * Create the booking record
     */
    private function createBookingRecord(array $data, int $customerId): object
    {
        return \App\Domain\Booking\Models\Booking::create([
            'tenant_id' => $data['tenant_id'],
            'uuid' => \Str::uuid(),
            'customer_id' => $customerId,
            'staff_id' => $data['staff_id'],
            'location_id' => $data['location_id'],
            'service_id' => $data['service_id'],
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => $data['duration_minutes'],
            'notes' => $data['notes'] ?? null,
            'status' => 'confirmed'
        ]);
    }

    /**
     * Generate secure tokens for customer actions
     */
    private function generateActionTokens(object $booking): void
    {
        // Reschedule token (valid for 24 hours before appointment)
        $this->tokenService->generateToken($booking->id, 'reschedule', 24);

        // Cancel token (valid for 48 hours)
        $this->tokenService->generateToken($booking->id, 'cancel', 48);

        // View token (valid for 30 days)
        $this->tokenService->generateToken($booking->id, 'view', 720);
    }

    /**
     * Schedule email reminders
     */
    private function scheduleReminders(object $booking): void
    {
        $scheduledAt = Carbon::parse($booking->scheduled_at);

        // Confirmation email (immediate)
        \App\Domain\Notification\Models\Reminder::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'type' => 'confirmation',
            'scheduled_at' => now()
        ]);

        // 48-hour reminder
        if ($scheduledAt->subHours(48) > now()) {
            \App\Domain\Notification\Models\Reminder::create([
                'tenant_id' => $booking->tenant_id,
                'booking_id' => $booking->id,
                'type' => '48h_reminder',
                'scheduled_at' => $scheduledAt->subHours(48)
            ]);
        }

        // 2-hour reminder
        if ($scheduledAt->subHours(2) > now()) {
            \App\Domain\Notification\Models\Reminder::create([
                'tenant_id' => $booking->tenant_id,
                'booking_id' => $booking->id,
                'type' => '2h_reminder',
                'scheduled_at' => $scheduledAt->subHours(2)
            ]);
        }
    }

    /**
     * Cancel booking with token validation
     */
    public function cancelBooking(int $bookingId, string $token): bool
    {
        return DB::transaction(function () use ($bookingId, $token) {
            // Verify token
            if (!$this->tokenService->verifyToken($token, $bookingId, 'cancel')) {
                throw new \App\Exceptions\InvalidTokenException('Invalid or expired cancellation token');
            }

            $booking = \App\Domain\Booking\Models\Booking::findOrFail($bookingId);

            // Check if booking can be cancelled
            if ($booking->status !== 'confirmed') {
                throw new \Exception('Booking cannot be cancelled');
            }

            // Update booking status
            $booking->update([
                'status' => 'cancelled',
                'cancelled_at' => now()
            ]);

            // Cancel pending reminders
            $this->cancelPendingReminders($booking);

            // Fire event
            event(new BookingCancelled($booking));

            return true;
        });
    }

    /**
     * Cancel pending reminders for cancelled booking
     */
    private function cancelPendingReminders(object $booking): void
    {
        \App\Domain\Notification\Models\Reminder::where('booking_id', $booking->id)
            ->whereNull('sent_at')
            ->delete();
    }
}