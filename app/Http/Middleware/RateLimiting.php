<?php

namespace App\Http\Middleware;

use App\Models\Tenant\LoginAttempt;
use App\Models\Tenant\SecurityEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class RateLimiting
{
    /**
     * Rate limiting configuration
     */
    protected array $config = [
        'login' => [
            'max_attempts' => 5,
            'window_minutes' => 15,
            'lockout_minutes' => 30,
        ],
        'api' => [
            'max_attempts' => 100,
            'window_minutes' => 1,
            'lockout_minutes' => 5,
        ],
        'password_reset' => [
            'max_attempts' => 3,
            'window_minutes' => 60,
            'lockout_minutes' => 60,
        ],
        'general' => [
            'max_attempts' => 60,
            'window_minutes' => 1,
            'lockout_minutes' => 5,
        ],
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $type = 'general'): Response
    {
        $limits = $this->config[$type] ?? $this->config['general'];
        $identifier = $this->getIdentifier($request, $type);

        // Check if currently rate limited
        if ($this->isRateLimited($identifier, $type)) {
            $this->logRateLimitViolation($request, $type, $identifier);
            return $this->respondWithRateLimit($request, $type);
        }

        // Process the request
        $response = $next($request);

        // Track the attempt
        $this->trackAttempt($request, $response, $identifier, $type);

        return $response;
    }

    /**
     * Get identifier for rate limiting
     */
    protected function getIdentifier(Request $request, string $type): string
    {
        switch ($type) {
            case 'login':
                // Use email + IP for login attempts
                $email = $request->input('email', 'unknown');
                return "login:{$email}:{$request->ip()}";

            case 'password_reset':
                // Use email for password reset
                $email = $request->input('email', 'unknown');
                return "password_reset:{$email}";

            case 'api':
                // Use user ID or IP for API calls
                $user = $request->user();
                $userId = $user ? $user->id : 'guest';
                return "api:{$userId}:{$request->ip()}";

            default:
                // Use IP for general rate limiting
                return "general:{$request->ip()}";
        }
    }

    /**
     * Check if identifier is rate limited
     */
    protected function isRateLimited(string $identifier, string $type): bool
    {
        $limits = $this->config[$type] ?? $this->config['general'];

        // Check if in lockout period
        $lockoutKey = "rate_limit:lockout:{$identifier}";
        if (Cache::has($lockoutKey)) {
            return true;
        }

        // Check attempt count in window
        $windowKey = "rate_limit:window:{$identifier}";
        $attempts = Cache::get($windowKey, 0);

        return $attempts >= $limits['max_attempts'];
    }

    /**
     * Track rate limiting attempt
     */
    protected function trackAttempt(Request $request, Response $response, string $identifier, string $type): void
    {
        $limits = $this->config[$type] ?? $this->config['general'];
        $windowKey = "rate_limit:window:{$identifier}";

        // Increment attempt counter
        $attempts = Cache::get($windowKey, 0) + 1;
        Cache::put($windowKey, $attempts, now()->addMinutes($limits['window_minutes']));

        // Check if we've exceeded the limit
        if ($attempts >= $limits['max_attempts']) {
            $this->triggerLockout($identifier, $type);
        }

        // For login attempts, also track in database
        if ($type === 'login') {
            $this->trackLoginAttempt($request, $response);
        }
    }

    /**
     * Trigger rate limiting lockout
     */
    protected function triggerLockout(string $identifier, string $type): void
    {
        $limits = $this->config[$type] ?? $this->config['general'];
        $lockoutKey = "rate_limit:lockout:{$identifier}";

        Cache::put($lockoutKey, true, now()->addMinutes($limits['lockout_minutes']));

        // Log security event
        SecurityEvent::log(
            'rate_limit_triggered',
            null,
            SecurityEvent::SEVERITY_MEDIUM,
            eventData: [
                'type' => $type,
                'identifier' => $identifier,
                'lockout_minutes' => $limits['lockout_minutes']
            ]
        );
    }

    /**
     * Track login attempt in database
     */
    protected function trackLoginAttempt(Request $request, Response $response): void
    {
        $email = $request->input('email');
        $status = $this->getLoginStatus($response);

        if ($email) {
            LoginAttempt::recordAttempt(
                $email,
                $request->ip(),
                $status,
                $request->header('User-Agent'),
                $status === 'failed' ? 'Rate limit' : null
            );
        }
    }

    /**
     * Get login status from response
     */
    protected function getLoginStatus(Response $response): string
    {
        if ($response->getStatusCode() === 429) {
            return 'blocked';
        }

        if ($response->getStatusCode() >= 400) {
            return 'failed';
        }

        return 'success';
    }

    /**
     * Log rate limit violation
     */
    protected function logRateLimitViolation(Request $request, string $type, string $identifier): void
    {
        SecurityEvent::logSuspiciousActivity(
            $request->user()?->id,
            'Rate limit violation',
            [
                'type' => $type,
                'identifier' => $identifier,
                'url' => $request->url(),
                'method' => $request->method(),
                'user_agent' => $request->header('User-Agent')
            ],
            SecurityEvent::SEVERITY_MEDIUM
        );
    }

    /**
     * Respond with rate limit error
     */
    protected function respondWithRateLimit(Request $request, string $type): Response
    {
        $limits = $this->config[$type] ?? $this->config['general'];

        $message = "Too many attempts. Please try again in {$limits['lockout_minutes']} minutes.";

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Too Many Requests',
                'message' => $message,
                'code' => 'RATE_LIMITED',
                'retry_after_minutes' => $limits['lockout_minutes']
            ], 429);
        }

        return back()->with('error', $message);
    }

    /**
     * Clear rate limit for identifier (admin function)
     */
    public static function clearRateLimit(string $identifier, string $type = null): bool
    {
        $patterns = [];

        if ($type) {
            $patterns[] = "rate_limit:window:{$type}:{$identifier}";
            $patterns[] = "rate_limit:lockout:{$type}:{$identifier}";
        } else {
            // Clear all rate limits for identifier
            foreach (['login', 'api', 'password_reset', 'general'] as $limitType) {
                $patterns[] = "rate_limit:window:{$limitType}:{$identifier}";
                $patterns[] = "rate_limit:lockout:{$limitType}:{$identifier}";
            }
        }

        $cleared = 0;
        foreach ($patterns as $pattern) {
            if (Cache::forget($pattern)) {
                $cleared++;
            }
        }

        return $cleared > 0;
    }

    /**
     * Get rate limit status for identifier
     */
    public static function getRateLimitStatus(string $identifier, string $type): array
    {
        $limits = (new self())->config[$type] ?? (new self())->config['general'];

        $windowKey = "rate_limit:window:{$identifier}";
        $lockoutKey = "rate_limit:lockout:{$identifier}";

        $attempts = Cache::get($windowKey, 0);
        $isLocked = Cache::has($lockoutKey);

        $windowTtl = Cache::ttl($windowKey);
        $lockoutTtl = Cache::ttl($lockoutKey);

        return [
            'is_rate_limited' => $isLocked || $attempts >= $limits['max_attempts'],
            'attempts' => $attempts,
            'max_attempts' => $limits['max_attempts'],
            'is_locked_out' => $isLocked,
            'window_resets_in_seconds' => max(0, $windowTtl),
            'lockout_expires_in_seconds' => max(0, $lockoutTtl),
            'remaining_attempts' => max(0, $limits['max_attempts'] - $attempts),
        ];
    }

    /**
     * Get rate limiting statistics
     */
    public static function getStatistics(): array
    {
        // This would require implementing cache pattern scanning
        // For now, return basic structure
        return [
            'active_lockouts' => 0,
            'total_attempts_today' => 0,
            'blocked_ips' => [],
            'most_limited_endpoints' => [],
        ];
    }
}