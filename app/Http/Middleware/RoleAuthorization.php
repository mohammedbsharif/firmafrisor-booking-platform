<?php

namespace App\Http\Middleware;

use App\Models\Tenant\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleAuthorization
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return $this->respondWithUnauthorized($request, 'Authentication required');
        }

        // If no roles specified, just check if user is staff
        if (empty($roles)) {
            $roles = ['staff', 'manager', 'admin'];
        }

        // Check if user has any of the required roles
        if (!in_array($user->role, $roles)) {
            SecurityEvent::logSuspiciousActivity(
                $user->id,
                'Unauthorized role access attempted',
                [
                    'user_role' => $user->role,
                    'required_roles' => $roles,
                    'requested_url' => $request->url(),
                    'method' => $request->method()
                ],
                SecurityEvent::SEVERITY_MEDIUM
            );

            return $this->respondWithForbidden($request, 'Insufficient permissions');
        }

        // Log access for admin-level actions
        if (in_array($user->role, ['admin']) && $request->isMethod('post', 'put', 'patch', 'delete')) {
            SecurityEvent::log(
                'admin_action',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: [
                    'action' => $request->route()?->getName() ?? $request->url(),
                    'method' => $request->method(),
                    'ip_address' => $request->ip()
                ]
            );
        }

        return $next($request);
    }

    /**
     * Respond with unauthorized error
     */
    protected function respondWithUnauthorized(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => $message,
                'code' => 'UNAUTHORIZED'
            ], 401);
        }

        return redirect()->route('login')->with('error', $message);
    }

    /**
     * Respond with forbidden error
     */
    protected function respondWithForbidden(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Forbidden',
                'message' => $message,
                'code' => 'FORBIDDEN'
            ], 403);
        }

        return redirect()->back()->with('error', $message);
    }
}