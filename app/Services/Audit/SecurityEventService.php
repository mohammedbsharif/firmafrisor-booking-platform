<?php

namespace App\Services\Audit;

use App\Models\Tenant\AuditLog;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\User;
use App\Models\Tenant\LoginAttempt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Carbon\Carbon;

class SecurityEventService
{
    // Security event types
    const EVENT_BRUTE_FORCE = 'brute_force_attack';
    const EVENT_CREDENTIAL_STUFFING = 'credential_stuffing';
    const EVENT_ACCOUNT_TAKEOVER = 'account_takeover';
    const EVENT_DATA_SCRAPING = 'data_scraping';
    const EVENT_SQL_INJECTION = 'sql_injection_attempt';
    const EVENT_XSS_ATTEMPT = 'xss_attempt';
    const EVENT_CSRF_VIOLATION = 'csrf_violation';
    const EVENT_RATE_LIMIT_EXCEEDED = 'rate_limit_exceeded';
    const EVENT_UNAUTHORIZED_ACCESS = 'unauthorized_access';
    const EVENT_PRIVILEGE_ESCALATION = 'privilege_escalation';
    const EVENT_SUSPICIOUS_BEHAVIOR = 'suspicious_behavior';
    const EVENT_MALWARE_DETECTION = 'malware_detection';

    // Risk score thresholds
    const RISK_LOW = 0.3;
    const RISK_MEDIUM = 0.6;
    const RISK_HIGH = 0.8;
    const RISK_CRITICAL = 0.9;

    protected array $alertChannels;
    protected array $automatedResponses;

    public function __construct()
    {
        $this->alertChannels = config('auth_security.notifications.channels', []);
        $this->automatedResponses = config('security.automated_responses', []);
    }

    /**
     * Log comprehensive security event
     */
    public function logSecurityEvent(
        string $eventType,
        ?int $userId = null,
        array $context = [],
        ?Request $request = null
    ): SecurityEvent {
        $request = $request ?? request();

        $riskScore = $this->calculateRiskScore($eventType, $context);
        $severity = $this->determineSeverity($riskScore);

        $eventData = [
            'user_id' => $userId,
            'event_type' => $eventType,
            'severity' => $severity,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'event_data' => $context,
            'location_data' => $this->getLocationData($request?->ip()),
            'is_suspicious' => $riskScore >= self::RISK_MEDIUM,
            'risk_score' => $riskScore,
            'occurred_at' => now(),
        ];

        $securityEvent = SecurityEvent::create($eventData);

        // Log to audit trail
        $this->logToAuditTrail($securityEvent);

        // Handle security response
        $this->handleSecurityResponse($securityEvent);

        return $securityEvent;
    }

    /**
     * Detect brute force attacks
     */
    public function detectBruteForceAttack(string $identifier, string $type = 'email'): bool
    {
        $timeWindow = 15; // minutes
        $threshold = 10; // attempts

        $key = "brute_force:{$type}:{$identifier}";
        $attempts = Cache::get($key, 0);

        if ($attempts >= $threshold) {
            $this->logSecurityEvent(
                self::EVENT_BRUTE_FORCE,
                null,
                [
                    'identifier' => $identifier,
                    'type' => $type,
                    'attempts' => $attempts,
                    'time_window' => $timeWindow,
                ]
            );

            // Implement IP blocking
            $this->blockIpAddress(request()->ip(), $timeWindow * 60);

            return true;
        }

        // Increment attempt counter
        Cache::put($key, $attempts + 1, $timeWindow * 60);

        return false;
    }

    /**
     * Detect credential stuffing patterns
     */
    public function detectCredentialStuffing(): bool
    {
        $ipAddress = request()->ip();
        $timeWindow = 60; // minutes
        $threshold = 20; // different email attempts

        $recentAttempts = LoginAttempt::where('ip_address', $ipAddress)
            ->where('created_at', '>=', now()->subMinutes($timeWindow))
            ->distinct('email')
            ->count();

        if ($recentAttempts >= $threshold) {
            $this->logSecurityEvent(
                self::EVENT_CREDENTIAL_STUFFING,
                null,
                [
                    'ip_address' => $ipAddress,
                    'unique_emails_attempted' => $recentAttempts,
                    'time_window' => $timeWindow,
                ]
            );

            $this->blockIpAddress($ipAddress, $timeWindow * 60);

            return true;
        }

        return false;
    }

    /**
     * Detect account takeover attempts
     */
    public function detectAccountTakeover(int $userId): bool
    {
        $user = User::find($userId);
        if (!$user) return false;

        $suspiciousIndicators = [];

        // Check for login from new location
        $recentLogin = SecurityEvent::where('user_id', $userId)
            ->where('event_type', SecurityEvent::EVENT_LOGIN)
            ->where('occurred_at', '>=', now()->subHour())
            ->first();

        if ($recentLogin) {
            $knownLocations = SecurityEvent::where('user_id', $userId)
                ->where('event_type', SecurityEvent::EVENT_LOGIN)
                ->where('occurred_at', '>=', now()->subDays(30))
                ->where('occurred_at', '<', now()->subHour())
                ->pluck('location_data')
                ->filter()
                ->map(fn($location) => $location['country'] ?? null)
                ->unique()
                ->values()
                ->toArray();

            $currentLocation = $recentLogin->location_data['country'] ?? null;

            if ($currentLocation && !in_array($currentLocation, $knownLocations)) {
                $suspiciousIndicators[] = 'new_location';
            }
        }

        // Check for rapid password changes
        $recentPasswordChanges = SecurityEvent::where('user_id', $userId)
            ->where('event_type', SecurityEvent::EVENT_PASSWORD_CHANGED)
            ->where('occurred_at', '>=', now()->subHours(24))
            ->count();

        if ($recentPasswordChanges > 1) {
            $suspiciousIndicators[] = 'multiple_password_changes';
        }

        // Check for unusual activity patterns
        $recentActivity = AuditLog::where('user_id', $userId)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        $averageActivity = AuditLog::where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays(7))
            ->where('created_at', '<', now()->subHour())
            ->count() / (7 * 24); // Average per hour

        if ($recentActivity > ($averageActivity * 5)) {
            $suspiciousIndicators[] = 'unusual_activity_volume';
        }

        if (count($suspiciousIndicators) >= 2) {
            $this->logSecurityEvent(
                self::EVENT_ACCOUNT_TAKEOVER,
                $userId,
                [
                    'indicators' => $suspiciousIndicators,
                    'recent_activity' => $recentActivity,
                    'average_activity' => $averageActivity,
                ]
            );

            // Automatic response: force password reset
            $this->forcePasswordReset($userId);

            return true;
        }

        return false;
    }

    /**
     * Detect data scraping attempts
     */
    public function detectDataScraping(): bool
    {
        $ipAddress = request()->ip();
        $timeWindow = 10; // minutes
        $requestThreshold = 100; // requests

        $key = "data_scraping:{$ipAddress}";
        $requests = Cache::get($key, 0);

        Cache::put($key, $requests + 1, $timeWindow * 60);

        if ($requests >= $requestThreshold) {
            $this->logSecurityEvent(
                self::EVENT_DATA_SCRAPING,
                null,
                [
                    'ip_address' => $ipAddress,
                    'requests_count' => $requests,
                    'time_window' => $timeWindow,
                ]
            );

            $this->implementRateLimit($ipAddress);

            return true;
        }

        return false;
    }

    /**
     * Detect SQL injection attempts
     */
    public function detectSqlInjection(array $inputData): bool
    {
        $sqlPatterns = [
            '/(\b(SELECT|INSERT|UPDATE|DELETE|DROP|CREATE|ALTER|EXEC|UNION)\b)/i',
            '/(\b(OR|AND)\s+\d+\s*=\s*\d+)/i',
            '/(\'|\")(\s*)(OR|AND)(\s*)(\'|\")/i',
            '/(\-\-|\#|\/\*)/i',
            '/(WAITFOR|DELAY|SLEEP|BENCHMARK)/i',
        ];

        foreach ($inputData as $key => $value) {
            if (is_string($value)) {
                foreach ($sqlPatterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        $this->logSecurityEvent(
                            self::EVENT_SQL_INJECTION,
                            auth()->id(),
                            [
                                'field' => $key,
                                'pattern_matched' => $pattern,
                                'input_value' => substr($value, 0, 100), // Truncate for logging
                            ]
                        );

                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Detect XSS attempts
     */
    public function detectXssAttempt(array $inputData): bool
    {
        $xssPatterns = [
            '/<script[^>]*>.*?<\/script>/i',
            '/javascript\s*:/i',
            '/on\w+\s*=/i',
            '/<iframe[^>]*>/i',
            '/<object[^>]*>/i',
            '/<embed[^>]*>/i',
        ];

        foreach ($inputData as $key => $value) {
            if (is_string($value)) {
                foreach ($xssPatterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        $this->logSecurityEvent(
                            self::EVENT_XSS_ATTEMPT,
                            auth()->id(),
                            [
                                'field' => $key,
                                'pattern_matched' => $pattern,
                                'input_value' => substr($value, 0, 100),
                            ]
                        );

                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Send security alert
     */
    public function sendSecurityAlert(AuditLog $auditLog): void
    {
        $alertData = [
            'event_type' => $auditLog->action,
            'severity' => $auditLog->severity,
            'description' => $auditLog->description,
            'user' => $auditLog->user_name ?: 'Unknown',
            'ip_address' => $auditLog->ip_address,
            'timestamp' => $auditLog->created_at,
            'metadata' => $auditLog->metadata,
        ];

        // Send email alerts
        if ($this->alertChannels['email'] ?? false) {
            $this->sendEmailAlert($alertData);
        }

        // Send Slack notifications
        if ($this->alertChannels['slack'] ?? false) {
            $this->sendSlackAlert($alertData);
        }

        // Send webhook notifications
        if ($this->alertChannels['webhook'] ?? false) {
            $this->sendWebhookAlert($alertData);
        }

        // Log alert sent
        Log::channel('security')->info('Security alert sent', $alertData);
    }

    /**
     * Calculate risk score for event
     */
    protected function calculateRiskScore(string $eventType, array $context): float
    {
        $baseScores = [
            self::EVENT_BRUTE_FORCE => 0.7,
            self::EVENT_CREDENTIAL_STUFFING => 0.8,
            self::EVENT_ACCOUNT_TAKEOVER => 0.9,
            self::EVENT_DATA_SCRAPING => 0.6,
            self::EVENT_SQL_INJECTION => 0.9,
            self::EVENT_XSS_ATTEMPT => 0.7,
            self::EVENT_PRIVILEGE_ESCALATION => 0.95,
            self::EVENT_UNAUTHORIZED_ACCESS => 0.8,
        ];

        $baseScore = $baseScores[$eventType] ?? 0.5;

        // Adjust based on context
        $adjustments = 0;

        // Previous offenses
        if (isset($context['previous_offenses']) && $context['previous_offenses'] > 0) {
            $adjustments += 0.1 * min($context['previous_offenses'], 3);
        }

        // Time of day (higher risk during off-hours)
        $hour = now()->hour;
        if ($hour < 6 || $hour > 22) {
            $adjustments += 0.1;
        }

        // Geographic anomaly
        if (isset($context['geographic_anomaly']) && $context['geographic_anomaly']) {
            $adjustments += 0.15;
        }

        // Multiple concurrent sessions
        if (isset($context['concurrent_sessions']) && $context['concurrent_sessions'] > 3) {
            $adjustments += 0.1;
        }

        return min(1.0, $baseScore + $adjustments);
    }

    /**
     * Determine severity based on risk score
     */
    protected function determineSeverity(float $riskScore): string
    {
        if ($riskScore >= self::RISK_CRITICAL) return SecurityEvent::SEVERITY_CRITICAL;
        if ($riskScore >= self::RISK_HIGH) return SecurityEvent::SEVERITY_HIGH;
        if ($riskScore >= self::RISK_MEDIUM) return SecurityEvent::SEVERITY_MEDIUM;

        return SecurityEvent::SEVERITY_LOW;
    }

    /**
     * Get location data from IP address
     */
    protected function getLocationData(?string $ipAddress): array
    {
        if (!$ipAddress || $ipAddress === '127.0.0.1') {
            return ['country' => 'Unknown', 'city' => 'Unknown'];
        }

        // Use a geolocation service (simplified for demo)
        $cacheKey = "geo_location:" . $ipAddress;

        return Cache::remember($cacheKey, 3600, function () use ($ipAddress) {
            // In production, integrate with a real geolocation service
            return [
                'country' => 'Unknown',
                'city' => 'Unknown',
                'latitude' => null,
                'longitude' => null,
            ];
        });
    }

    /**
     * Log security event to audit trail
     */
    protected function logToAuditTrail(SecurityEvent $securityEvent): void
    {
        AuditLog::create([
            'category' => 'security',
            'action' => $securityEvent->event_type,
            'description' => $securityEvent->description,
            'severity' => $securityEvent->severity,
            'user_id' => $securityEvent->user_id,
            'ip_address' => $securityEvent->ip_address,
            'user_agent' => $securityEvent->user_agent,
            'metadata' => [
                'security_event_id' => $securityEvent->id,
                'risk_score' => $securityEvent->risk_score,
                'event_data' => $securityEvent->event_data,
            ],
            'is_sensitive' => true,
            'requires_notification' => $securityEvent->severity === SecurityEvent::SEVERITY_CRITICAL,
            'created_at' => $securityEvent->occurred_at,
        ]);
    }

    /**
     * Handle security response based on event severity
     */
    protected function handleSecurityResponse(SecurityEvent $securityEvent): void
    {
        switch ($securityEvent->severity) {
            case SecurityEvent::SEVERITY_CRITICAL:
                $this->handleCriticalEvent($securityEvent);
                break;
            case SecurityEvent::SEVERITY_HIGH:
                $this->handleHighSeverityEvent($securityEvent);
                break;
            case SecurityEvent::SEVERITY_MEDIUM:
                $this->handleMediumSeverityEvent($securityEvent);
                break;
        }
    }

    /**
     * Handle critical security events
     */
    protected function handleCriticalEvent(SecurityEvent $securityEvent): void
    {
        // Immediate automated response
        if ($securityEvent->user_id) {
            $this->lockUserAccount($securityEvent->user_id);
        }

        if ($securityEvent->ip_address) {
            $this->blockIpAddress($securityEvent->ip_address, 3600); // 1 hour block
        }

        // Send immediate alerts
        $this->sendSecurityAlert(AuditLog::where([
            'metadata->security_event_id' => $securityEvent->id
        ])->first());
    }

    /**
     * Handle high severity events
     */
    protected function handleHighSeverityEvent(SecurityEvent $securityEvent): void
    {
        // Conditional automated response
        if ($this->shouldTriggerAutomatedResponse($securityEvent)) {
            if ($securityEvent->user_id) {
                $this->requireAdditionalAuthentication($securityEvent->user_id);
            }

            if ($securityEvent->ip_address) {
                $this->implementRateLimit($securityEvent->ip_address);
            }
        }
    }

    /**
     * Handle medium severity events
     */
    protected function handleMediumSeverityEvent(SecurityEvent $securityEvent): void
    {
        // Log and monitor
        if ($securityEvent->user_id) {
            $this->increaseUserMonitoring($securityEvent->user_id);
        }
    }

    /**
     * Block IP address
     */
    protected function blockIpAddress(string $ipAddress, int $duration): void
    {
        Cache::put("blocked_ip:{$ipAddress}", true, $duration);

        Log::channel('security')->warning("IP address blocked", [
            'ip_address' => $ipAddress,
            'duration' => $duration,
        ]);
    }

    /**
     * Lock user account
     */
    protected function lockUserAccount(int $userId): void
    {
        $user = User::find($userId);
        if ($user) {
            $user->update([
                'is_locked' => true,
                'locked_at' => now(),
                'lock_reason' => 'Automatic security response',
            ]);

            SecurityEvent::logAccountLock($userId, true, [
                'reason' => 'Automatic security response',
                'triggered_by' => 'security_system',
            ]);
        }
    }

    /**
     * Force password reset
     */
    protected function forcePasswordReset(int $userId): void
    {
        $user = User::find($userId);
        if ($user) {
            $user->update(['must_change_password' => true]);

            // Invalidate all sessions
            $user->sessions()->delete();
        }
    }

    /**
     * Implement rate limiting
     */
    protected function implementRateLimit(string $ipAddress): void
    {
        Cache::put("rate_limited:{$ipAddress}", true, 900); // 15 minutes
    }

    /**
     * Require additional authentication
     */
    protected function requireAdditionalAuthentication(int $userId): void
    {
        Cache::put("require_2fa:{$userId}", true, 3600); // 1 hour
    }

    /**
     * Increase user monitoring
     */
    protected function increaseUserMonitoring(int $userId): void
    {
        Cache::put("enhanced_monitoring:{$userId}", true, 86400); // 24 hours
    }

    /**
     * Check if should trigger automated response
     */
    protected function shouldTriggerAutomatedResponse(SecurityEvent $securityEvent): bool
    {
        // Check frequency of similar events
        $recentEvents = SecurityEvent::where('event_type', $securityEvent->event_type)
            ->where('ip_address', $securityEvent->ip_address)
            ->where('occurred_at', '>=', now()->subHour())
            ->count();

        return $recentEvents >= 3;
    }

    /**
     * Send email alert
     */
    protected function sendEmailAlert(array $alertData): void
    {
        $adminEmail = config('app.admin_email');
        if ($adminEmail) {
            Mail::to($adminEmail)->send(new \App\Mail\SecurityAlertMail($alertData));
        }
    }

    /**
     * Send Slack alert
     */
    protected function sendSlackAlert(array $alertData): void
    {
        $webhookUrl = config('services.slack.security_webhook');
        if ($webhookUrl) {
            // Implement Slack webhook notification
            // This would integrate with your Slack webhook
        }
    }

    /**
     * Send webhook alert
     */
    protected function sendWebhookAlert(array $alertData): void
    {
        $webhookUrl = config('security.webhook_url');
        if ($webhookUrl) {
            // Implement custom webhook notification
            // This would send to your custom security monitoring system
        }
    }

    /**
     * Get security statistics
     */
    public function getSecurityStatistics(int $hours = 24): array
    {
        $since = now()->subHours($hours);

        return [
            'total_events' => SecurityEvent::where('occurred_at', '>=', $since)->count(),
            'by_severity' => SecurityEvent::where('occurred_at', '>=', $since)
                ->selectRaw('severity, count(*) as count')
                ->groupBy('severity')
                ->pluck('count', 'severity')
                ->toArray(),
            'by_type' => SecurityEvent::where('occurred_at', '>=', $since)
                ->selectRaw('event_type, count(*) as count')
                ->groupBy('event_type')
                ->pluck('count', 'event_type')
                ->toArray(),
            'suspicious_events' => SecurityEvent::where('occurred_at', '>=', $since)
                ->where('is_suspicious', true)
                ->count(),
            'blocked_ips' => $this->getBlockedIpCount(),
            'locked_accounts' => User::where('is_locked', true)->count(),
        ];
    }

    /**
     * Get count of currently blocked IPs
     */
    protected function getBlockedIpCount(): int
    {
        // This would need to be implemented based on your caching strategy
        // For now, return a placeholder
        return 0;
    }
}