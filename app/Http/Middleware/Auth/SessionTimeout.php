<?php

namespace App\Http\Middleware\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use App\Services\Auth\SessionService;

class SessionTimeout
{
    protected SessionService $sessionService;

    public function __construct(SessionService $sessionService)
    {
        $this->sessionService = $sessionService;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, int $timeoutMinutes = null): Response
    {
        $session = $request->attributes->get('session');

        if (!$session) {
            return $next($request);
        }

        $timeoutMinutes = $timeoutMinutes ?? config('session.lifetime', 120);

        // Check if session has timed out
        if ($this->hasTimedOut($session, $timeoutMinutes)) {
            $this->sessionService->invalidateSession($session->session_id);

            return $this->sessionExpiredResponse($request);
        }

        // Check if session is close to expiring and should be warned
        $warningThreshold = config('auth.session.warning_threshold', 5); // 5 minutes
        if ($this->isCloseToExpiring($session, $warningThreshold)) {
            $response = $next($request);

            if ($request->expectsJson()) {
                $response->header('X-Session-Warning', 'Session expires soon');
                $response->header('X-Session-Expires-At', $session->expires_at->toISOString());
            }

            return $response;
        }

        return $next($request);
    }

    /**
     * Check if session has timed out
     */
    protected function hasTimedOut($session, int $timeoutMinutes): bool
    {
        if (!$session->last_activity) {
            return false;
        }

        return $session->last_activity->addMinutes($timeoutMinutes)->isPast();
    }

    /**
     * Check if session is close to expiring
     */
    protected function isCloseToExpiring($session, int $warningMinutes): bool
    {
        if (!$session->expires_at) {
            return false;
        }

        return $session->expires_at->subMinutes($warningMinutes)->isPast();
    }

    /**
     * Return session expired response
     */
    protected function sessionExpiredResponse(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Session has expired',
                'code' => 'SESSION_EXPIRED'
            ], 401);
        }

        return redirect()->route('login')
            ->with('warning', 'Your session has expired. Please log in again.');
    }
}