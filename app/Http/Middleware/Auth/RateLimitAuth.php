<?php

namespace App\Http\Middleware\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use App\Models\Tenant\LoginAttempt;

class RateLimitAuth
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $type = 'login'): Response
    {
        $key = $this->resolveRequestSignature($request, $type);
        $maxAttempts = $this->getMaxAttempts($type);
        $decayMinutes = $this->getDecayMinutes($type);

        if ($this->tooManyAttempts($key, $maxAttempts, $decayMinutes)) {
            return $this->buildResponse($request, $key, $maxAttempts, $decayMinutes);
        }

        $response = $next($request);

        // Increment attempts after processing
        $this->incrementAttempts($key, $decayMinutes);

        return $response;
    }

    /**
     * Resolve request signature for rate limiting
     */
    protected function resolveRequestSignature(Request $request, string $type): string
    {
        $ip = $request->ip();

        switch ($type) {
            case 'login':
                $email = $request->input('email', '');
                return "login_attempts:{$ip}:{$email}";

            case '2fa':
                $tempToken = $request->input('temp_token', '');
                return "2fa_attempts:{$ip}:{$tempToken}";

            case 'password':
                $email = $request->input('email', $request->user()?->email ?? '');
                return "password_attempts:{$ip}:{$email}";

            default:
                return "auth_attempts:{$type}:{$ip}";
        }
    }

    /**
     * Get maximum attempts for rate limit type
     */
    protected function getMaxAttempts(string $type): int
    {
        return match ($type) {
            'login' => 5,
            '2fa' => 3,
            'password' => 3,
            default => 5,
        };
    }

    /**
     * Get decay minutes for rate limit type
     */
    protected function getDecayMinutes(string $type): int
    {
        return match ($type) {
            'login' => 15,
            '2fa' => 10,
            'password' => 60,
            default => 15,
        };
    }

    /**
     * Determine if the given key has been "accessed" too many times
     */
    protected function tooManyAttempts(string $key, int $maxAttempts, int $decayMinutes): bool
    {
        $attempts = Cache::get($key, 0);
        return $attempts >= $maxAttempts;
    }

    /**
     * Increment the counter for a given key
     */
    protected function incrementAttempts(string $key, int $decayMinutes): int
    {
        $attempts = Cache::get($key, 0) + 1;
        Cache::put($key, $attempts, now()->addMinutes($decayMinutes));
        return $attempts;
    }

    /**
     * Build the rate limit response
     */
    protected function buildResponse(Request $request, string $key, int $maxAttempts, int $decayMinutes): Response
    {
        $retryAfter = $this->getTimeUntilNextRetry($key, $decayMinutes);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Too many attempts. Please try again later.',
                'code' => 'RATE_LIMITED',
                'retry_after' => $retryAfter,
                'max_attempts' => $maxAttempts,
            ], 429)
            ->header('Retry-After', $retryAfter)
            ->header('X-RateLimit-Limit', $maxAttempts)
            ->header('X-RateLimit-Remaining', 0);
        }

        return response()->view('errors.429', [
            'message' => 'Too many attempts. Please try again later.',
            'retry_after' => $retryAfter,
        ], 429)
        ->header('Retry-After', $retryAfter);
    }

    /**
     * Get the number of seconds until the next retry
     */
    protected function getTimeUntilNextRetry(string $key, int $decayMinutes): int
    {
        $cacheKey = $key . ':timer';
        $expiresAt = Cache::get($cacheKey);

        if (!$expiresAt) {
            $expiresAt = now()->addMinutes($decayMinutes);
            Cache::put($cacheKey, $expiresAt, $decayMinutes);
        }

        return max(0, $expiresAt->diffInSeconds(now()));
    }

    /**
     * Clear rate limit for a key
     */
    public static function clearRateLimit(string $key): void
    {
        Cache::forget($key);
        Cache::forget($key . ':timer');
    }

    /**
     * Get remaining attempts for a key
     */
    public static function getRemainingAttempts(string $key, int $maxAttempts): int
    {
        $attempts = Cache::get($key, 0);
        return max(0, $maxAttempts - $attempts);
    }
}