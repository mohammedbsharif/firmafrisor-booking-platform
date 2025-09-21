<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\BookingService;
use App\Services\AvailabilityService;
use App\Services\PaymentService;
use App\Services\CalendarService;

class BookingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(BookingService::class, function ($app) {
            return new BookingService(
                $app->make(AvailabilityService::class),
                $app->make(PaymentService::class),
                $app->make(CalendarService::class)
            );
        });

        $this->app->singleton(AvailabilityService::class, function ($app) {
            return new AvailabilityService();
        });

        $this->app->singleton(PaymentService::class, function ($app) {
            return new PaymentService();
        });

        $this->app->singleton(CalendarService::class, function ($app) {
            return new CalendarService();
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Register booking-related event listeners
        $this->registerBookingEvents();

        // Register booking validation rules
        $this->registerBookingValidationRules();
    }

    /**
     * Register booking-related event listeners
     */
    private function registerBookingEvents(): void
    {
        // Listen for booking created event
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\BookingCreated::class,
            [\App\Listeners\SendBookingConfirmation::class, 'handle']
        );

        // Listen for booking cancelled event
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\BookingCancelled::class,
            [\App\Listeners\SendCancellationNotification::class, 'handle']
        );

        // Listen for booking reminder event
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\BookingReminder::class,
            [\App\Listeners\SendBookingReminder::class, 'handle']
        );
    }

    /**
     * Register booking-specific validation rules
     */
    private function registerBookingValidationRules(): void
    {
        \Illuminate\Support\Facades\Validator::extend('available_time_slot', function ($attribute, $value, $parameters, $validator) {
            // Validate that the time slot is available
            $data = $validator->getData();
            $staffId = $data['staff_id'] ?? null;
            $serviceId = $data['service_id'] ?? null;
            $date = $data['booking_date'] ?? null;

            if (!$staffId || !$serviceId || !$date) {
                return false;
            }

            $availabilityService = app(AvailabilityService::class);
            return $availabilityService->isTimeSlotAvailable($staffId, $serviceId, $date, $value);
        });

        \Illuminate\Support\Facades\Validator::extend('within_business_hours', function ($attribute, $value, $parameters, $validator) {
            // Validate that the time is within business hours
            $data = $validator->getData();
            $staffId = $data['staff_id'] ?? null;
            $date = $data['booking_date'] ?? null;

            if (!$staffId || !$date) {
                return false;
            }

            $availabilityService = app(AvailabilityService::class);
            return $availabilityService->isWithinBusinessHours($staffId, $date, $value);
        });

        \Illuminate\Support\Facades\Validator::extend('future_booking', function ($attribute, $value, $parameters, $validator) {
            // Validate that the booking is in the future
            $data = $validator->getData();
            $time = $data['start_time'] ?? null;

            if (!$time) {
                return false;
            }

            $bookingDateTime = \Carbon\Carbon::parse($value . ' ' . $time);
            return $bookingDateTime->isFuture();
        });
    }
}