<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\Notifications\NotificationScheduler;
use App\Services\Notifications\NotificationDeliveryService;
use App\Services\Notifications\ScheduleOptimizer;
use App\Services\Notifications\ReminderService;
use App\Services\Notifications\Channels\EmailChannel;
use App\Services\Notifications\Channels\SmsChannel;
use App\Services\Notifications\Channels\PushChannel;

/**
 * Notification System Service Provider
 * Registers all notification services and their dependencies
 */
class NotificationServiceProvider extends ServiceProvider
{
    /**
     * Register services
     */
    public function register(): void
    {
        // Register channel services
        $this->app->singleton(EmailChannel::class, function ($app) {
            return new EmailChannel();
        });

        $this->app->singleton(SmsChannel::class, function ($app) {
            return new SmsChannel();
        });

        $this->app->singleton(PushChannel::class, function ($app) {
            return new PushChannel();
        });

        // Register core services
        $this->app->singleton(ScheduleOptimizer::class, function ($app) {
            return new ScheduleOptimizer();
        });

        $this->app->singleton(ReminderService::class, function ($app) {
            return new ReminderService();
        });

        $this->app->singleton(NotificationDeliveryService::class, function ($app) {
            return new NotificationDeliveryService(
                $app->make(EmailChannel::class),
                $app->make(SmsChannel::class),
                $app->make(PushChannel::class)
            );
        });

        $this->app->singleton(NotificationScheduler::class, function ($app) {
            return new NotificationScheduler(
                $app->make(ReminderService::class),
                $app->make(ScheduleOptimizer::class)
            );
        });
    }

    /**
     * Bootstrap services
     */
    public function boot(): void
    {
        // Register console commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Console\Commands\ProcessNotificationQueue::class,
                \App\Console\Commands\ProcessHighPriorityQueue::class,
                \App\Console\Commands\RetryFailedNotifications::class,
                \App\Console\Commands\NotificationQueueMaintenance::class,
            ]);
        }

        // Register event listeners
        $this->registerEventListeners();

        // Publish configuration files
        $this->publishes([
            __DIR__.'/../../storage/cron/notification-cron-config.txt' => storage_path('cron/notification-cron-config.txt'),
        ], 'notification-cron');
    }

    /**
     * Register event listeners for automatic notification scheduling
     */
    protected function registerEventListeners(): void
    {
        // Listen for booking events to automatically schedule notifications
        $this->app['events']->listen(
            \App\Events\BookingCreated::class,
            function ($event) {
                $scheduler = $this->app->make(NotificationScheduler::class);
                $scheduler->scheduleBookingReminders($event->booking);
            }
        );

        $this->app['events']->listen(
            \App\Events\BookingCancelled::class,
            function ($event) {
                $scheduler = $this->app->make(NotificationScheduler::class);
                $scheduler->cancelBookingReminders($event->booking->id);
            }
        );

        $this->app['events']->listen(
            \App\Events\BookingRescheduled::class,
            function ($event) {
                $scheduler = $this->app->make(NotificationScheduler::class);
                $scheduler->rescheduleBookingReminders($event->booking);
            }
        );

        // Listen for staff notification triggers
        $this->app['events']->listen(
            \App\Events\BookingCreated::class,
            function ($event) {
                $scheduler = $this->app->make(NotificationScheduler::class);
                $scheduler->scheduleStaffNotification(
                    'new_booking_staff',
                    ['booking' => $event->booking],
                    $event->booking->tenant_id
                );
            }
        );
    }

    /**
     * Get the services provided by the provider
     */
    public function provides(): array
    {
        return [
            NotificationScheduler::class,
            NotificationDeliveryService::class,
            ScheduleOptimizer::class,
            ReminderService::class,
            EmailChannel::class,
            SmsChannel::class,
            PushChannel::class,
        ];
    }
}