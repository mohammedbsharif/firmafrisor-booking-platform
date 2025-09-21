<?php

namespace App\Services;

use App\Models\Tenant\ActionToken;
use App\Models\Tenant\Booking;
use App\Models\Tenant\SecurityEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Carbon\Carbon;

class TokenService
{
    protected const RATE_LIMIT_MAX_ATTEMPTS = 5;
    protected const RATE_LIMIT_DECAY_MINUTES = 15;

    /**
     * Validate token with comprehensive security checks
     */
    public function validateToken(string $token, array $context = []): array
    {
        $ipAddress = $context['ip'] ?? null;
        $userAgent = $context['user_agent'] ?? null;

        // Rate limiting check
        if ($this->isRateLimited($ipAddress)) {
            $this->logSecurityEvent('token_rate_limited', $token, $context);
            return [
                'valid' => false,
                'error' => 'rate_limited',
                'message' => 'For mange forsøg. Prøv igen senere.',
                'token' => null
            ];
        }

        // Find token
        $actionToken = ActionToken::where('token', $token)->first();

        if (!$actionToken) {
            $this->incrementRateLimit($ipAddress);
            $this->logSecurityEvent('token_not_found', $token, $context);
            return [
                'valid' => false,
                'error' => 'not_found',
                'message' => 'Ugyldigt link.',
                'token' => null
            ];
        }

        // Validate token
        if (!$actionToken->isValid($ipAddress)) {
            $this->incrementRateLimit($ipAddress);
            $this->logSecurityEvent('token_invalid', $token, $context);

            if ($actionToken->isExpired()) {
                return [
                    'valid' => false,
                    'error' => 'expired',
                    'message' => 'Linket er udløbet.',
                    'token' => $actionToken
                ];
            }

            return [
                'valid' => false,
                'error' => 'invalid',
                'message' => 'Linket er ikke længere gyldigt.',
                'token' => $actionToken
            ];
        }

        $this->logSecurityEvent('token_validated', $token, $context);

        return [
            'valid' => true,
            'error' => null,
            'message' => 'Token gyldigt.',
            'token' => $actionToken
        ];
    }

    /**
     * Use a token for an action
     */
    public function useToken(ActionToken $token, string $action, array $context = []): array
    {
        if (!$token->isValid($context['ip'] ?? null)) {
            return [
                'success' => false,
                'error' => 'invalid_token',
                'message' => 'Token er ikke længere gyldigt.'
            ];
        }

        // Check if action is allowed for this token type
        if (!$this->isActionAllowed($token, $action)) {
            return [
                'success' => false,
                'error' => 'action_not_allowed',
                'message' => 'Handling ikke tilladt for denne type link.'
            ];
        }

        // Use the token
        $used = $token->use(array_merge($context, ['action' => $action]));

        if (!$used) {
            return [
                'success' => false,
                'error' => 'token_use_failed',
                'message' => 'Token kunne ikke bruges.'
            ];
        }

        $this->logSecurityEvent('token_action_performed', $token->token, array_merge($context, [
            'action' => $action,
            'booking_id' => $token->booking_id
        ]));

        return [
            'success' => true,
            'error' => null,
            'message' => 'Handling udført.'
        ];
    }

    /**
     * Check if an action is allowed for a token type
     */
    protected function isActionAllowed(ActionToken $token, string $action): bool
    {
        $allowedActions = [
            ActionToken::TYPE_BOOKING_CANCELLATION => ['cancel'],
            ActionToken::TYPE_BOOKING_RESCHEDULE => ['reschedule'],
            ActionToken::TYPE_COMBINED_ACTION => ['cancel', 'reschedule'],
            ActionToken::TYPE_BOOKING_CONFIRMATION => ['confirm'],
            ActionToken::TYPE_FEEDBACK_REQUEST => ['feedback'],
            ActionToken::TYPE_CHECK_IN => ['check_in'],
        ];

        return in_array($action, $allowedActions[$token->type] ?? []);
    }

    /**
     * Generate tokens for a booking
     */
    public function generateBookingTokens(Booking $booking, array $types = ['combined']): array
    {
        $tokens = [];

        foreach ($types as $type) {
            switch ($type) {
                case 'combined':
                    $tokens['combined'] = ActionToken::createForCombinedActions($booking);
                    break;
                case 'reschedule':
                    $tokens['reschedule'] = ActionToken::createForBookingReschedule($booking);
                    break;
                case 'cancel':
                    $tokens['cancel'] = ActionToken::createForBookingCancellation($booking);
                    break;
                case 'confirmation':
                    $tokens['confirmation'] = ActionToken::createForBookingConfirmation($booking);
                    break;
                case 'feedback':
                    $tokens['feedback'] = ActionToken::createForFeedback($booking);
                    break;
                case 'check_in':
                    $tokens['check_in'] = ActionToken::createForCheckIn($booking);
                    break;
            }
        }

        return $tokens;
    }

    /**
     * Regenerate expired tokens
     */
    public function regenerateTokens(Booking $booking, array $types = null): array
    {
        // Invalidate existing active tokens if regenerating
        if ($types === null) {
            $booking->actionTokens()
                ->where('is_active', true)
                ->update(['is_active' => false]);
        } else {
            $booking->actionTokens()
                ->whereIn('type', $types)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        // Generate new tokens
        $typesToGenerate = $types ?? ['combined'];
        return $this->generateBookingTokens($booking, $typesToGenerate);
    }

    /**
     * Check if IP is rate limited
     */
    protected function isRateLimited(string $ipAddress = null): bool
    {
        if (!$ipAddress) {
            return false;
        }

        return RateLimiter::tooManyAttempts(
            "token_validation:{$ipAddress}",
            self::RATE_LIMIT_MAX_ATTEMPTS
        );
    }

    /**
     * Increment rate limit counter
     */
    protected function incrementRateLimit(string $ipAddress = null): void
    {
        if (!$ipAddress) {
            return;
        }

        RateLimiter::hit(
            "token_validation:{$ipAddress}",
            self::RATE_LIMIT_DECAY_MINUTES * 60
        );
    }

    /**
     * Log security events
     */
    protected function logSecurityEvent(string $event, string $token, array $context = []): void
    {
        SecurityEvent::create([
            'event_type' => $event,
            'model_type' => 'TokenService',
            'model_id' => null,
            'ip_address' => $context['ip'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
            'context' => array_merge($context, [
                'token' => substr($token, 0, 8) . '...' // Log only first 8 chars for security
            ]),
        ]);
    }

    /**
     * Clean up expired tokens
     */
    public function cleanupExpiredTokens(int $daysOld = 30): int
    {
        $count = ActionToken::needsCleanup($daysOld)->count();

        ActionToken::needsCleanup($daysOld)->delete();

        Log::info("Cleaned up {$count} expired tokens older than {$daysOld} days");

        return $count;
    }

    /**
     * Get token usage statistics
     */
    public function getTokenStats(int $days = 30): array
    {
        $since = now()->subDays($days);

        return [
            'total_created' => ActionToken::where('created_at', '>=', $since)->count(),
            'total_used' => ActionToken::where('used_at', '>=', $since)->count(),
            'by_type' => ActionToken::where('created_at', '>=', $since)
                ->selectRaw('type, count(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type')
                ->toArray(),
            'expired_unused' => ActionToken::where('created_at', '>=', $since)
                ->where('expires_at', '<', now())
                ->whereNull('used_at')
                ->count(),
            'usage_rate' => ActionToken::where('created_at', '>=', $since)->count() > 0
                ? round(ActionToken::where('used_at', '>=', $since)->count() / ActionToken::where('created_at', '>=', $since)->count() * 100, 2)
                : 0
        ];
    }

    /**
     * Check token security health
     */
    public function checkTokenSecurity(): array
    {
        $issues = [];
        $stats = $this->getTokenStats(7); // Last 7 days

        // Check for unusual usage patterns
        if ($stats['usage_rate'] < 10) {
            $issues[] = 'Low token usage rate - possible delivery issues';
        }

        if ($stats['usage_rate'] > 90) {
            $issues[] = 'Very high token usage rate - possible automation or abuse';
        }

        // Check for high number of expired unused tokens
        if ($stats['expired_unused'] > ($stats['total_created'] * 0.5)) {
            $issues[] = 'High number of expired unused tokens - check notification delivery';
        }

        // Check security events
        $securityEvents = SecurityEvent::where('model_type', 'TokenService')
            ->where('created_at', '>=', now()->subDays(7))
            ->where('event_type', 'like', '%rate_limited%')
            ->count();

        if ($securityEvents > 100) {
            $issues[] = 'High number of rate limiting events - possible abuse attempts';
        }

        return [
            'healthy' => empty($issues),
            'issues' => $issues,
            'stats' => $stats,
            'security_events' => $securityEvents
        ];
    }
}