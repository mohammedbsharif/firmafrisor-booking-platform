<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TenantSessionConfig
{
    /**
     * Handle an incoming request to configure tenant-specific sessions.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get('tenant');

        if ($tenant) {
            $this->configureTenantSession($tenant);
        }

        return $next($request);
    }

    /**
     * Configure tenant-specific session settings.
     */
    protected function configureTenantSession($tenant): void
    {
        $appName = Str::slug(config('app.name', 'laravel'), '_');
        $sessionName = $appName . '_tenant_' . $tenant->id . '_session';

        // Set tenant-specific session cookie name
        config(['session.cookie' => $sessionName]);

        // Set tenant-specific session domain
        $primaryDomain = $tenant->primaryDomain();
        if ($primaryDomain) {
            config(['session.domain' => '.' . $primaryDomain->domain]);
        }

        // Configure session path to be tenant-specific
        config(['session.path' => '/']);

        // Ensure session is secure in production
        if (config('app.env') === 'production') {
            config(['session.secure' => true]);
        }
    }
}