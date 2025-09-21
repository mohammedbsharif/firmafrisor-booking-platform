<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class TenantRouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     */
    public const HOME = '/dashboard';

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            // Central application routes (main domain)
            Route::middleware(['web', 'central'])
                ->domain(config('tenancy.central_domain'))
                ->group(base_path('routes/web.php'));

            // Admin routes (admin subdomain)
            Route::middleware(['web', 'central', 'admin'])
                ->domain('admin.' . str_replace('app.', '', config('tenancy.central_domain')))
                ->prefix('admin')
                ->group(base_path('routes/admin.php'));

            // API routes for central application
            Route::middleware(['api', 'central'])
                ->domain(config('tenancy.central_domain'))
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            // Tenant routes (subdomains)
            Route::middleware(['web', 'tenant'])
                ->domain('{subdomain}' . config('tenancy.domain_suffix'))
                ->group(base_path('routes/tenant.php'));

            // Tenant API routes
            Route::middleware(['api', 'tenant'])
                ->domain('{subdomain}' . config('tenancy.domain_suffix'))
                ->prefix('api')
                ->group(base_path('routes/tenant-api.php'));

            // Fallback routes for custom domains
            $this->registerCustomDomainRoutes();
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // General API rate limiting
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Tenant-specific rate limiting
        RateLimiter::for('tenant-api', function (Request $request) {
            $tenant = $request->attributes->get('tenant');
            $baseLimit = $this->getTenantRateLimit($tenant);

            return Limit::perMinute($baseLimit)->by(
                ($tenant?->id ?? 'guest') . ':' . ($request->user()?->id ?: $request->ip())
            );
        });

        // Authentication rate limiting
        RateLimiter::for('auth', function (Request $request) {
            return [
                Limit::perMinute(5)->by($request->ip()),
                Limit::perMinute(3)->by($request->input('email') . $request->ip()),
            ];
        });

        // Booking creation rate limiting
        RateLimiter::for('booking', function (Request $request) {
            $tenant = $request->attributes->get('tenant');

            return Limit::perMinute(10)->by(
                ($tenant?->id ?? 'guest') . ':' . $request->ip()
            );
        });

        // File upload rate limiting
        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });
    }

    /**
     * Get rate limit for tenant based on plan.
     */
    protected function getTenantRateLimit($tenant): int
    {
        if (!$tenant) {
            return 30;
        }

        return match ($tenant->plan) {
            'basic' => 60,
            'premium' => 120,
            'enterprise' => 300,
            default => 30,
        };
    }

    /**
     * Register routes for custom domains.
     */
    protected function registerCustomDomainRoutes(): void
    {
        // This will handle custom domains that don't follow the subdomain pattern
        Route::middleware(['web', 'resolve-custom-domain'])
            ->group(function () {
                Route::get('/{any}', function () {
                    $tenant = request()->attributes->get('tenant');

                    if ($tenant) {
                        // Redirect to tenant routes
                        return redirect()->route('tenant.home');
                    }

                    // Show 404 for invalid domains
                    abort(404);
                })->where('any', '.*')->name('custom-domain.fallback');
            });
    }
}

class TenantRouteMiddleware
{
    /**
     * Handle tenant route resolution.
     */
    public function handle(Request $request, \Closure $next)
    {
        // Apply tenant middleware stack
        return app(\App\Http\Middleware\SubdomainTenantResolver::class)
            ->handle($request, function ($request) use ($next) {
                return app(\App\Http\Middleware\DatabaseSwitcher::class)
                    ->handle($request, function ($request) use ($next) {
                        return app(\App\Http\Middleware\TenantSecurity::class)
                            ->handle($request, $next);
                    });
            });
    }
}