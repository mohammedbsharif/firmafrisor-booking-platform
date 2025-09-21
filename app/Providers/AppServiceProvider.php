<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Pagination\Paginator;
use Carbon\Carbon;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register development tools in local environment
        if ($this->app->environment('local')) {
            // Register debug tools if needed
        }

        // Register core services
        $this->app->singleton('BookingService', function ($app) {
            return new \App\Services\BookingService();
        });

        $this->app->singleton('TenantService', function ($app) {
            return new \App\Services\TenantService();
        });

        $this->app->singleton('NotificationService', function ($app) {
            return new \App\Services\NotificationService();
        });

        $this->app->singleton('GdprService', function ($app) {
            return new \App\Services\GdprService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Set default string length for MySQL
        Schema::defaultStringLength(191);

        // Set default locale to Danish
        Carbon::setLocale('da');

        // Use Bootstrap 5 for pagination
        Paginator::useBootstrapFive();

        // Share tenant data with all views
        View::composer('*', function ($view) {
            $tenant = app()->bound('tenant') ? app('tenant') : null;
            $view->with('currentTenant', $tenant);
        });

        // Custom validation rules
        $this->registerCustomValidationRules();

        // GDPR compliance middleware
        $this->registerGdprMiddleware();
    }

    /**
     * Register custom validation rules
     */
    private function registerCustomValidationRules(): void
    {
        \Illuminate\Support\Facades\Validator::extend('danish_phone', function ($attribute, $value, $parameters, $validator) {
            // Danish phone number validation
            return preg_match('/^(\+45\s?)?[2-9]\d{7}$/', $value);
        });

        \Illuminate\Support\Facades\Validator::extend('danish_postal_code', function ($attribute, $value, $parameters, $validator) {
            // Danish postal code validation
            return preg_match('/^\d{4}$/', $value);
        });

        \Illuminate\Support\Facades\Validator::extend('business_hours', function ($attribute, $value, $parameters, $validator) {
            // Business hours validation (HH:MM format)
            return preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $value);
        });
    }

    /**
     * Register GDPR compliance middleware
     */
    private function registerGdprMiddleware(): void
    {
        // Add any GDPR-specific middleware registration here
        // This could include data anonymization, consent tracking, etc.
    }
}