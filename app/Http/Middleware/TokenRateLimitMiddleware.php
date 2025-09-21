<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TokenRateLimitMiddleware
{
    /**
     * Handle an incoming request for token actions with rate limiting
     */
    public function handle(Request $request, Closure $next, int $maxAttempts = 10, int $decayMinutes = 15): Response
    {
        $key = $this->getRateLimitKey($request);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $this->logSecurityEvent($request, 'rate_limit_exceeded');

            return response()->json([
                'success' => false,
                'error' => 'rate_limited',
                'message' => 'For mange forsøg. Prøv igen senere.',
                'retry_after' => RateLimiter::availableIn($key)
            ], 429);
        }

        RateLimiter::hit($key, $decayMinutes * 60);

        $response = $next($request);

        // If the request failed, we don't reset the rate limiter
        // This prevents brute force attacks
        if ($response->getStatusCode() >= 400) {
            $this->logSecurityEvent($request, 'failed_token_action');
        } else {
            // On successful requests, we can be more lenient
            RateLimiter::clear($key);
        }

        return $response;
    }

    /**
     * Generate rate limit key based on IP and token
     */
    protected function getRateLimitKey(Request $request): string
    {
        $ip = $request->ip();
        $token = $request->route('token') ?? 'unknown';

        // Use first 8 chars of token for grouping without exposing full token
        $tokenPrefix = substr($token, 0, 8);

        return "token_actions:{$ip}:{$tokenPrefix}";
    }

    /**
     * Log security events
     */
    protected function logSecurityEvent(Request $request, string $event): void
    {
        Log::warning("Token security event: {$event}", [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'route' => $request->route()?->getName(),
            'token_prefix' => substr($request->route('token') ?? '', 0, 8),
            'timestamp' => now()->toISOString()
        ]);
    }
}