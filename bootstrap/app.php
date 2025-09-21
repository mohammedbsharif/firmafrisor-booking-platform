<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Central domain routes
            Route::middleware(['web', 'central'])
                ->domain(config('tenancy.central_domain'))
                ->group(base_path('routes/web.php'));

            // Admin routes
            Route::middleware(['web', 'admin'])
                ->domain('admin.' . str_replace('app.', '', config('tenancy.central_domain')))
                ->prefix('admin')
                ->group(base_path('routes/admin.php'));

            // Tenant subdomain routes
            Route::middleware(['web', 'tenant.resolve', 'tenant.database', 'tenant.security'])
                ->domain('{subdomain}' . config('tenancy.domain_suffix'))
                ->group(base_path('routes/tenant.php'));

            // Tenant API routes
            Route::middleware(['api', 'tenant.resolve', 'tenant.database', 'tenant.security'])
                ->domain('{subdomain}' . config('tenancy.domain_suffix'))
                ->prefix('api')
                ->group(base_path('routes/tenant-api.php'));

            // Central API routes
            Route::middleware(['api', 'central'])
                ->domain(config('tenancy.central_domain'))
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            // Authentication routes
            Route::middleware(['web'])
                ->group(base_path('routes/auth.php'));
        }
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(prepend: [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);

        $middleware->alias([
            // Tenant middleware
            'tenant.resolve' => \App\Http\Middleware\SubdomainTenantResolver::class,
            'tenant.database' => \App\Http\Middleware\DatabaseSwitcher::class,
            'tenant.security' => \App\Http\Middleware\TenantSecurity::class,

            // Central middleware
            'central' => \App\Http\Middleware\CentralMiddleware::class,

            // Admin middleware
            'admin' => \App\Http\Middleware\AdminMiddleware::class,

            // Permission middleware
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,

            // Authentication middleware
            'auth.require' => \App\Http\Middleware\Auth\RequireAuth::class,
            '2fa' => \App\Http\Middleware\Auth\RequireTwoFactor::class,
            'role.auth' => \App\Http\Middleware\Auth\RoleAuthorization::class,
            'throttle.auth' => \App\Http\Middleware\Auth\RateLimitAuth::class,
            'session.timeout' => \App\Http\Middleware\Auth\SessionTimeout::class,

            // Token action middleware
            'token-actions' => \App\Http\Middleware\TokenRateLimitMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\RuntimeException $e, $request) {
            if (str_contains($e->getMessage(), 'tenant database')) {
                return response()->view('tenant.inactive', [
                    'tenant' => $request->attributes->get('tenant'),
                    'message' => 'Service temporarily unavailable. Please try again later.'
                ], 503);
            }
        });

        $exceptions->render(function (Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedException $e) {
            return response()->view('errors.tenant-not-found', [], 404);
        });
    })
    ->create();