<?php

namespace App\Providers;

use App\Services\Availability\AvailabilityEngine;
use App\Services\Availability\SlotGenerator;
use App\Services\Availability\TimezoneHandler;
use App\Services\Availability\CapacityManager;
use App\Services\Availability\ScheduleCalculator;
use App\Services\Availability\AvailabilityCache;
use App\Services\Availability\BookingLock;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Log;

/**
 * Service provider for the availability engine and related services
 * Handles dependency injection and configuration
 */
class AvailabilityServiceProvider extends ServiceProvider
{
    /**
     * Register services
     */
    public function register(): void
    {
        // Register TimezoneHandler as singleton
        $this->app->singleton(TimezoneHandler::class, function ($app) {
            $timezone = config('app.timezone', 'Europe/Copenhagen');
            return new TimezoneHandler($timezone);
        });

        // Register AvailabilityCache as singleton
        $this->app->singleton(AvailabilityCache::class, function ($app) {
            return new AvailabilityCache();
        });

        // Register SlotGenerator
        $this->app->bind(SlotGenerator::class, function ($app) {
            return new SlotGenerator(
                $app->make(TimezoneHandler::class)
            );
        });

        // Register CapacityManager
        $this->app->bind(CapacityManager::class, function ($app) {
            return new CapacityManager(
                $app->make(TimezoneHandler::class)
            );
        });

        // Register ScheduleCalculator
        $this->app->bind(ScheduleCalculator::class, function ($app) {
            return new ScheduleCalculator(
                $app->make(TimezoneHandler::class)
            );
        });

        // Register BookingLock
        $this->app->bind(BookingLock::class, function ($app) {
            return new BookingLock(
                $app->make(TimezoneHandler::class)
            );
        });

        // Register AvailabilityEngine as singleton
        $this->app->singleton(AvailabilityEngine::class, function ($app) {
            return new AvailabilityEngine(
                $app->make(SlotGenerator::class),
                $app->make(TimezoneHandler::class),
                $app->make(CapacityManager::class),
                $app->make(ScheduleCalculator::class),
                $app->make(AvailabilityCache::class)
            );
        });

        // Register alias for easier access
        $this->app->alias(AvailabilityEngine::class, 'availability.engine');
        $this->app->alias(TimezoneHandler::class, 'availability.timezone');
        $this->app->alias(AvailabilityCache::class, 'availability.cache');
        $this->app->alias(BookingLock::class, 'availability.lock');
    }

    /**
     * Bootstrap services
     */
    public function boot(): void
    {
        // Publish configuration
        $this->publishes([
            __DIR__ . '/../../config/availability.php' => config_path('availability.php'),
        ], 'availability-config');

        // Log that the availability engine is ready
        if ($this->app->environment('local')) {
            Log::info('Availability Engine initialized', [
                'timezone' => config('app.timezone'),
                'cache_driver' => config('cache.default'),
                'redis_available' => $this->isRedisAvailable()
            ]);
        }
    }

    /**
     * Get the services provided by the provider
     */
    public function provides(): array
    {
        return [
            AvailabilityEngine::class,
            SlotGenerator::class,
            TimezoneHandler::class,
            CapacityManager::class,
            ScheduleCalculator::class,
            AvailabilityCache::class,
            BookingLock::class,
            'availability.engine',
            'availability.timezone',
            'availability.cache',
            'availability.lock'
        ];
    }

    /**
     * Check if Redis is available
     */
    protected function isRedisAvailable(): bool
    {
        try {
            return config('cache.default') === 'redis' &&
                   extension_loaded('redis') &&
                   class_exists('Illuminate\Support\Facades\Redis');
        } catch (\Exception $e) {
            return false;
        }
    }
}