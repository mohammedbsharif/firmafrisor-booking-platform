<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CentralMiddleware
{
    /**
     * Handle an incoming request for central application.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Ensure we're using the central database connection
        $this->ensureCentralConnection();

        // Clear any tenant context
        $this->clearTenantContext();

        // Add central context headers
        $response = $next($request);

        return $this->addCentralHeaders($response);
    }

    /**
     * Ensure central database connection is active.
     */
    protected function ensureCentralConnection(): void
    {
        $centralConnection = config('tenancy.central_connection', 'mysql');
        DB::setDefaultConnection($centralConnection);
    }

    /**
     * Clear any existing tenant context.
     */
    protected function clearTenantContext(): void
    {
        if (app()->bound('tenant')) {
            app()->forgetInstance('tenant');
        }
    }

    /**
     * Add central application headers.
     */
    protected function addCentralHeaders(Response $response): Response
    {
        $response->headers->set('X-Application-Context', 'central');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}