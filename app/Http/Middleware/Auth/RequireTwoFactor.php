<?php

namespace App\Http\Middleware\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RequireTwoFactor
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $this->unauthorizedResponse($request, 'Authentication required');
        }

        // Check if 2FA is required for this user
        if (!$user->requiresTwoFactor()) {
            return $next($request);
        }

        // Check if 2FA is enabled
        if (!$user->hasTwoFactorEnabled()) {
            return $this->twoFactorSetupRequired($request);
        }

        // If we get here, 2FA is properly set up and verified during login
        return $next($request);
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
     * Handle 2FA setup requirement
     */
    protected function twoFactorSetupRequired(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => '2FA setup required',
                'code' => 'TWO_FACTOR_SETUP_REQUIRED'
            ], 422);
        }

        return redirect()->route('2fa.setup')
            ->with('info', '2FA setup is required for your account.');
    }
}