<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Ensure user is authenticated
        if (!Auth::check()) {
            return redirect()->route('admin.login');
        }

        $user = Auth::user();

        // Check if user has admin role or is super admin
        if (!$user->hasRole(['admin', 'super-admin'])) {
            abort(403, 'Unauthorized access to admin area.');
        }

        // For super-admin, allow access to all tenants
        if ($user->hasRole('super-admin')) {
            return $next($request);
        }

        // For regular admin, check tenant access
        $tenant = $request->attributes->get('tenant');
        if ($tenant && !$user->canAccessTenant($tenant)) {
            abort(403, 'Unauthorized access to this tenant.');
        }

        return $next($request);
    }
}