<?php

namespace App\Http\Middleware\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use App\Services\Auth\SessionService;

class RequireAuth
{
    protected SessionService $sessionService;

    public function __construct(SessionService $sessionService)
    {
        $this->sessionService = $sessionService;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->getTokenFromRequest($request);

        if (!$token) {
            return $this->unauthorizedResponse($request, 'Authentication token required');
        }

        $session = $this->sessionService->getSession($token);

        if (!$session || !$session->isActive()) {
            return $this->unauthorizedResponse($request, 'Invalid or expired session');
        }

        $user = $session->user;

        if (!$user || !$user->is_active) {
            return $this->unauthorizedResponse($request, 'User account is inactive');
        }

        if ($user->isAccountLocked()) {
            return $this->unauthorizedResponse($request, 'Account is locked');
        }

        if ($user->mustChangePassword()) {
            return $this->passwordChangeRequired($request, $user);
        }

        // Update session activity
        $session->updateActivity();

        // Set user and session in request
        $request->setUserResolver(fn() => $user);
        $request->attributes->set('session', $session);

        return $next($request);
    }

    /**
     * Get authentication token from request
     */
    protected function getTokenFromRequest(Request $request): ?string
    {
        // Try Authorization header first
        $token = $request->bearerToken();

        if ($token) {
            return $token;
        }

        // Try session token
        if ($request->hasSession()) {
            return $request->session()->getId();
        }

        // Try cookie token
        return $request->cookie('auth_token');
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
     * Handle password change requirement
     */
    protected function passwordChangeRequired(Request $request, $user): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Password change required',
                'code' => 'PASSWORD_CHANGE_REQUIRED',
                'user_id' => $user->id
            ], 422);
        }

        return redirect()->route('password.change')
            ->with('warning', 'Your password has expired and must be changed.');
    }
}