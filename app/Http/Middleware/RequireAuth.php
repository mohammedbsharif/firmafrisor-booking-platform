<?php

namespace App\Http\Middleware;

use App\Services\Auth\SessionService;
use App\Models\Tenant\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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
    public function handle(Request $request, Closure $next, ...$guards): Response
    {
        // Get session token from various sources
        $token = $this->getTokenFromRequest($request);

        if (!$token) {
            return $this->respondWithUnauthorized($request, 'No authentication token provided');
        }

        // Validate session
        $validation = $this->sessionService->validateSession($token, $request);

        if (!$validation['valid']) {
            return $this->respondWithUnauthorized($request, $validation['error']);
        }

        $user = $validation['user'];
        $session = $validation['session'];

        // Check if user account is active
        if (!$user->is_active) {
            SecurityEvent::logSuspiciousActivity(
                $user->id,
                'Inactive user attempted to access system',
                ['session_id' => $session->session_id]
            );
            return $this->respondWithUnauthorized($request, 'Account is inactive');
        }

        // Check if account is locked
        if ($user->isAccountLocked()) {
            SecurityEvent::logSuspiciousActivity(
                $user->id,
                'Locked user attempted to access system',
                ['session_id' => $session->session_id]
            );
            return $this->respondWithUnauthorized($request, 'Account is locked');
        }

        // Check if user must change password
        if ($user->mustChangePassword()) {
            return $this->respondWithPasswordChangeRequired($request, $user);
        }

        // Check force logout
        if ($user->force_logout_at && $session->created_at->lt($user->force_logout_at)) {
            $this->sessionService->invalidateSession($session->session_id);
            return $this->respondWithUnauthorized($request, 'Session invalidated');
        }

        // Set user on request
        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        // Add session info to request
        $request->attributes->set('session', $session);
        $request->attributes->set('user', $user);

        return $next($request);
    }

    /**
     * Get authentication token from request
     */
    protected function getTokenFromRequest(Request $request): ?string
    {
        // Check Authorization header
        $authHeader = $request->header('Authorization');
        if ($authHeader && str_starts_with($authHeader, 'Bearer ')) {
            return substr($authHeader, 7);
        }

        // Check API token header
        $apiToken = $request->header('X-API-Token');
        if ($apiToken) {
            return $apiToken;
        }

        // Check session cookie for web routes
        if ($request->hasSession()) {
            $sessionId = $request->session()->getId();
            if ($sessionId) {
                return $sessionId;
            }
        }

        // Check query parameter (for specific cases like password reset)
        return $request->query('token');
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
     * Respond with password change required
     */
    protected function respondWithPasswordChangeRequired(Request $request, $user): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Password Change Required',
                'message' => 'You must change your password before continuing.',
                'code' => 'PASSWORD_CHANGE_REQUIRED',
                'redirect_to' => route('password.change')
            ], 403);
        }

        return redirect()->route('password.change')
            ->with('warning', 'You must change your password before continuing.');
    }
}