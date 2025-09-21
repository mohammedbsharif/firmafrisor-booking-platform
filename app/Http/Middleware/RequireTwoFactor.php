<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactorService;
use App\Models\Tenant\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactor
{
    protected TwoFactorService $twoFactorService;

    public function __construct(TwoFactorService $twoFactorService)
    {
        $this->twoFactorService = $twoFactorService;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $this->respondWithUnauthorized($request, 'Authentication required');
        }

        // Check if 2FA is required for this user
        if (!$user->requiresTwoFactor()) {
            return $next($request);
        }

        // Check if 2FA is enabled
        if (!$user->hasTwoFactorEnabled()) {
            SecurityEvent::log(
                'two_factor_setup_required',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: ['required_but_not_setup' => true]
            );

            return $this->respondWith2FASetupRequired($request);
        }

        // Check if current session was authenticated with 2FA
        $session = $request->attributes->get('session');
        if ($session && !$this->wasSessionAuthenticatedWith2FA($session)) {
            SecurityEvent::log(
                'two_factor_verification_required',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: ['session_id' => $session->session_id]
            );

            return $this->respondWith2FARequired($request);
        }

        return $next($request);
    }

    /**
     * Check if session was authenticated with 2FA
     */
    protected function wasSessionAuthenticatedWith2FA($session): bool
    {
        // Check if session metadata indicates 2FA was used
        $metadata = $session->metadata ?? [];
        return isset($metadata['two_factor_verified']) && $metadata['two_factor_verified'] === true;
    }

    /**
     * Respond with 2FA setup required
     */
    protected function respondWith2FASetupRequired(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => '2FA Setup Required',
                'message' => 'Two-factor authentication setup is required for your account.',
                'code' => 'TWO_FACTOR_SETUP_REQUIRED',
                'setup_url' => route('2fa.setup')
            ], 403);
        }

        return redirect()->route('2fa.setup')
            ->with('warning', 'Two-factor authentication setup is required for your account.');
    }

    /**
     * Respond with 2FA verification required
     */
    protected function respondWith2FARequired(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => '2FA Verification Required',
                'message' => 'Two-factor authentication verification is required.',
                'code' => 'TWO_FACTOR_REQUIRED',
                'verify_url' => route('2fa.verify')
            ], 403);
        }

        return redirect()->route('2fa.verify')
            ->with('info', 'Please verify your identity with two-factor authentication.');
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
}