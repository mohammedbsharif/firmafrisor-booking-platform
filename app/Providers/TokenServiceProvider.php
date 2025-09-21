<?php

namespace App\Providers;

use App\Services\TokenService;
use App\Services\PolicyService;
use App\Services\RescheduleService;
use App\Services\CancellationService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class TokenServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Register the core services
        $this->app->singleton(TokenService::class, function ($app) {
            return new TokenService();
        });

        $this->app->singleton(PolicyService::class, function ($app) {
            return new PolicyService();
        });

        $this->app->singleton(RescheduleService::class, function ($app) {
            return new RescheduleService(
                $app->make(PolicyService::class),
                $app->make(TokenService::class)
            );
        });

        $this->app->singleton(CancellationService::class, function ($app) {
            return new CancellationService(
                $app->make(PolicyService::class),
                $app->make(TokenService::class)
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Schedule token cleanup
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);

            // Clean up expired tokens daily at 2 AM
            $schedule->call(function () {
                $tokenService = app(TokenService::class);
                $cleaned = $tokenService->cleanupExpiredTokens();

                \Illuminate\Support\Facades\Log::info("Token cleanup completed", [
                    'tokens_cleaned' => $cleaned,
                    'timestamp' => now()->toISOString()
                ]);
            })->dailyAt('02:00')->name('cleanup-expired-tokens');

            // Generate security health report weekly
            $schedule->call(function () {
                $tokenService = app(TokenService::class);
                $health = $tokenService->checkTokenSecurity();

                \Illuminate\Support\Facades\Log::info("Token security health check", $health);

                // If there are issues, send notification to admin
                if (!$health['healthy']) {
                    // You could send an email notification here
                    \Illuminate\Support\Facades\Log::warning("Token security issues detected", [
                        'issues' => $health['issues']
                    ]);
                }
            })->weekly()->mondays()->at('08:00')->name('token-security-check');
        });

        // Register custom validation rules
        $this->registerValidationRules();

        // Register custom middleware
        $this->registerMiddleware();
    }

    /**
     * Register custom validation rules
     */
    protected function registerValidationRules(): void
    {
        \Illuminate\Support\Facades\Validator::extend('booking_token', function ($attribute, $value, $parameters, $validator) {
            // Validate token format
            if (!is_string($value) || strlen($value) !== 64) {
                return false;
            }

            // Check if token exists and is valid
            $tokenService = app(TokenService::class);
            $validation = $tokenService->validateToken($value);

            return $validation['valid'];
        });

        \Illuminate\Support\Facades\Validator::extend('future_booking_time', function ($attribute, $value, $parameters, $validator) {
            try {
                $date = \Carbon\Carbon::parse($value);

                // Must be in the future
                if ($date->isPast()) {
                    return false;
                }

                // Must be within reasonable booking window (e.g., 1 year)
                $maxFuture = now()->addYear();
                if ($date->isAfter($maxFuture)) {
                    return false;
                }

                return true;
            } catch (\Exception $e) {
                return false;
            }
        });

        \Illuminate\Support\Facades\Validator::extend('business_hours', function ($attribute, $value, $parameters, $validator) {
            try {
                $date = \Carbon\Carbon::parse($value);
                $policyService = app(PolicyService::class);

                // This would check against business hours
                // For now, simple check for reasonable hours
                $hour = $date->hour;
                $dayOfWeek = $date->dayOfWeek;

                // Monday to Friday: 9 AM to 6 PM
                if ($dayOfWeek >= 1 && $dayOfWeek <= 5) {
                    return $hour >= 9 && $hour < 18;
                }

                // Saturday: 10 AM to 4 PM
                if ($dayOfWeek === 6) {
                    return $hour >= 10 && $hour < 16;
                }

                // Closed on Sunday
                return false;
            } catch (\Exception $e) {
                return false;
            }
        });
    }

    /**
     * Register custom middleware
     */
    protected function registerMiddleware(): void
    {
        $router = $this->app['router'];

        // Register middleware groups specific to token actions
        $router->middlewareGroup('token.security', [
            'throttle:60,1',
            'token-actions:10,15', // 10 attempts per 15 minutes
        ]);

        $router->middlewareGroup('token.strict', [
            'throttle:30,1',
            'token-actions:5,30', // 5 attempts per 30 minutes
        ]);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            TokenService::class,
            PolicyService::class,
            RescheduleService::class,
            CancellationService::class,
        ];
    }
}