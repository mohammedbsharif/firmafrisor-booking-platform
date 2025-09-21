<?php

namespace App\Http\Middleware\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RoleAuthorization
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return $this->unauthorizedResponse($request, 'Authentication required');
        }

        if (!$user->is_active) {
            return $this->forbiddenResponse($request, 'Account is inactive');
        }

        if ($user->isAccountLocked()) {
            return $this->forbiddenResponse($request, 'Account is locked');
        }

        // Check if user has any of the required roles
        if (!$this->hasAnyRole($user, $roles)) {
            return $this->forbiddenResponse($request, 'Insufficient permissions');
        }

        return $next($request);
    }

    /**
     * Check if user has any of the required roles
     */
    protected function hasAnyRole($user, array $roles): bool
    {
        if (empty($roles)) {
            return true;
        }

        $userRole = $user->role;

        // Admin can access everything
        if ($userRole === 'admin') {
            return true;
        }

        // Check direct role matches
        if (in_array($userRole, $roles)) {
            return true;
        }

        // Check role hierarchy
        $roleHierarchy = [
            'admin' => ['admin', 'manager', 'staff'],
            'manager' => ['manager', 'staff'],
            'staff' => ['staff'],
        ];

        $allowedRoles = $roleHierarchy[$userRole] ?? [$userRole];

        return !empty(array_intersect($roles, $allowedRoles));
    }

    /**
     * Return unauthorized response
     */
    protected function unauthorizedResponse(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => $message,
                'code' => 'UNAUTHORIZED'
            ], 401);
        }

        return redirect()->guest(route('login'))
            ->with('error', $message);
    }

    /**
     * Return forbidden response
     */
    protected function forbiddenResponse(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => $message,
                'code' => 'FORBIDDEN'
            ], 403);
        }

        abort(403, $message);
    }
}