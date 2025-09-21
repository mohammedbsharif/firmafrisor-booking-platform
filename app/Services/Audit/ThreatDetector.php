<?php

namespace App\Services\Audit;

use App\Models\Tenant\AuditLog;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\User;
use App\Models\Tenant\LoginAttempt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Carbon\Carbon;

class ThreatDetector
{
    // Threat categories
    const THREAT_BRUTE_FORCE = 'brute_force';
    const THREAT_CREDENTIAL_STUFFING = 'credential_stuffing';
    const THREAT_ACCOUNT_TAKEOVER = 'account_takeover';
    const THREAT_DATA_EXFILTRATION = 'data_exfiltration';
    const THREAT_PRIVILEGE_ESCALATION = 'privilege_escalation';
    const THREAT_INJECTION_ATTACK = 'injection_attack';
    const THREAT_DDOS = 'ddos';
    const THREAT_BOT_ACTIVITY = 'bot_activity';
    const THREAT_INSIDER_THREAT = 'insider_threat';
    const THREAT_SESSION_HIJACKING = 'session_hijacking';

    // Threat indicators
    protected array $threatIndicators = [];
    protected array $riskScores = [];
    protected array $automatedResponses = [];

    public function __construct()
    {
        $this->loadThreatIntelligence();
        $this->initializeAutomatedResponses();
    }

    /**
     * Analyze event data for threats
     */
    public function analyze(array $eventData): array
    {
        $threats = [];
        $overallRiskScore = 0.0;
        $indicators = [];

        // Analyze each threat category
        $threatAnalyses = [
            $this->analyzeBruteForce($eventData),
            $this->analyzeCredentialStuffing($eventData),
            $this->analyzeAccountTakeover($eventData),
            $this->analyzeDataExfiltration($eventData),
            $this->analyzePrivilegeEscalation($eventData),
            $this->analyzeInjectionAttacks($eventData),
            $this->analyzeDDoS($eventData),
            $this->analyzeBotActivity($eventData),
            $this->analyzeInsiderThreat($eventData),
            $this->analyzeSessionHijacking($eventData),
        ];

        foreach ($threatAnalyses as $analysis) {
            if ($analysis['is_threat']) {
                $threats[] = $analysis['threat_type'];
                $overallRiskScore = max($overallRiskScore, $analysis['risk_score']);
                $indicators = array_merge($indicators, $analysis['indicators']);
            }
        }

        // Apply machine learning-based scoring
        $mlScore = $this->applyMachineLearningScore($eventData, $threats);
        $overallRiskScore = max($overallRiskScore, $mlScore);

        return [
            'is_threat' => !empty($threats),
            'threats' => array_unique($threats),
            'score' => min(1.0, $overallRiskScore),
            'indicators' => array_unique($indicators),
            'confidence' => $this->calculateConfidence($threats, $indicators),
            'recommended_actions' => $this->getRecommendedActions($threats, $overallRiskScore),
        ];
    }

    /**
     * Analyze brute force patterns
     */
    protected function analyzeBruteForce(array $eventData): array
    {
        $isLoginEvent = isset($eventData['action']) &&
                       in_array($eventData['action'], ['login', 'login_failed']);

        if (!$isLoginEvent) {
            return ['is_threat' => false];
        }

        $ipAddress = $eventData['ip_address'] ?? null;
        $email = $eventData['user_email'] ?? null;

        $indicators = [];
        $riskScore = 0.0;

        if ($ipAddress) {
            // Check failed login attempts from IP
            $ipFailures = LoginAttempt::where('ip_address', $ipAddress)
                ->where('status', 'failed')
                ->where('created_at', '>=', now()->subMinutes(15))
                ->count();

            if ($ipFailures >= 5) {
                $indicators[] = 'excessive_ip_failures';
                $riskScore += 0.6;
            }

            // Check rapid succession attempts
            $recentAttempts = LoginAttempt::where('ip_address', $ipAddress)
                ->where('created_at', '>=', now()->subMinutes(5))
                ->orderBy('created_at')
                ->get();

            if ($recentAttempts->count() >= 10) {
                $indicators[] = 'rapid_succession_attempts';
                $riskScore += 0.4;
            }

            // Check for distributed attempts
            if ($this->isDistributedAttack($ipAddress)) {
                $indicators[] = 'distributed_attack_pattern';
                $riskScore += 0.5;
            }
        }

        if ($email) {
            // Check attempts against specific email
            $emailFailures = LoginAttempt::where('email', $email)
                ->where('status', 'failed')
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($emailFailures >= 10) {
                $indicators[] = 'targeted_email_attack';
                $riskScore += 0.7;
            }
        }

        return [
            'is_threat' => $riskScore > 0.5,
            'threat_type' => self::THREAT_BRUTE_FORCE,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze credential stuffing patterns
     */
    protected function analyzeCredentialStuffing(array $eventData): array
    {
        $ipAddress = $eventData['ip_address'] ?? null;
        if (!$ipAddress) {
            return ['is_threat' => false];
        }

        $indicators = [];
        $riskScore = 0.0;

        // Check for multiple unique email attempts from same IP
        $uniqueEmails = LoginAttempt::where('ip_address', $ipAddress)
            ->where('created_at', '>=', now()->subHour())
            ->distinct('email')
            ->count();

        if ($uniqueEmails >= 15) {
            $indicators[] = 'multiple_email_attempts';
            $riskScore += 0.7;
        }

        // Check for systematic user agent patterns
        $userAgents = LoginAttempt::where('ip_address', $ipAddress)
            ->where('created_at', '>=', now()->subHour())
            ->distinct('user_agent')
            ->count();

        if ($userAgents === 1 && $uniqueEmails > 10) {
            $indicators[] = 'systematic_user_agent';
            $riskScore += 0.3;
        }

        // Check for timing patterns (too regular)
        $attemptTimes = LoginAttempt::where('ip_address', $ipAddress)
            ->where('created_at', '>=', now()->subHour())
            ->orderBy('created_at')
            ->pluck('created_at')
            ->toArray();

        if ($this->hasRegularTimingPattern($attemptTimes)) {
            $indicators[] = 'regular_timing_pattern';
            $riskScore += 0.4;
        }

        return [
            'is_threat' => $riskScore > 0.6,
            'threat_type' => self::THREAT_CREDENTIAL_STUFFING,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze account takeover patterns
     */
    protected function analyzeAccountTakeover(array $eventData): array
    {
        $userId = $eventData['user_id'] ?? null;
        if (!$userId) {
            return ['is_threat' => false];
        }

        $indicators = [];
        $riskScore = 0.0;

        // Check for successful login after multiple failures
        if (isset($eventData['action']) && $eventData['action'] === 'login') {
            $recentFailures = LoginAttempt::where('email', $eventData['user_email'])
                ->where('status', 'failed')
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($recentFailures >= 5) {
                $indicators[] = 'login_after_failures';
                $riskScore += 0.6;
            }
        }

        // Check for login from new location
        $currentIp = $eventData['ip_address'];
        $knownIps = SecurityEvent::where('user_id', $userId)
            ->where('event_type', SecurityEvent::EVENT_LOGIN)
            ->where('occurred_at', '>=', now()->subDays(30))
            ->distinct('ip_address')
            ->pluck('ip_address')
            ->toArray();

        if (!in_array($currentIp, $knownIps)) {
            $indicators[] = 'new_location_login';
            $riskScore += 0.4;

            // Higher risk if from different country
            if ($this->isDifferentCountry($currentIp, $knownIps)) {
                $indicators[] = 'foreign_country_login';
                $riskScore += 0.3;
            }
        }

        // Check for immediate privilege usage
        if ($this->hasImmediatePrivilegeUsage($userId)) {
            $indicators[] = 'immediate_privilege_usage';
            $riskScore += 0.5;
        }

        // Check for password change immediately after login
        if ($this->hasImmediatePasswordChange($userId)) {
            $indicators[] = 'immediate_password_change';
            $riskScore += 0.7;
        }

        return [
            'is_threat' => $riskScore > 0.6,
            'threat_type' => self::THREAT_ACCOUNT_TAKEOVER,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze data exfiltration patterns
     */
    protected function analyzeDataExfiltration(array $eventData): array
    {
        $indicators = [];
        $riskScore = 0.0;

        // Check for bulk data access
        if (isset($eventData['category']) && $eventData['category'] === 'data_access') {
            $userId = $eventData['user_id'];

            // Check recent data access volume
            $recentDataAccess = AuditLog::where('user_id', $userId)
                ->where('category', 'data_access')
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($recentDataAccess >= 20) {
                $indicators[] = 'bulk_data_access';
                $riskScore += 0.6;
            }

            // Check for customer data access
            $customerDataAccess = AuditLog::where('user_id', $userId)
                ->where('category', 'data_access')
                ->where('model_type', 'App\\Models\\Tenant\\Customer')
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($customerDataAccess >= 10) {
                $indicators[] = 'customer_data_bulk_access';
                $riskScore += 0.7;
            }

            // Check for export activities
            if (isset($eventData['action']) && strpos($eventData['action'], 'export') !== false) {
                $indicators[] = 'data_export_activity';
                $riskScore += 0.5;

                // Check for multiple exports
                $recentExports = AuditLog::where('user_id', $userId)
                    ->where('action', 'like', '%export%')
                    ->where('created_at', '>=', now()->subHour())
                    ->count();

                if ($recentExports >= 3) {
                    $indicators[] = 'multiple_exports';
                    $riskScore += 0.4;
                }
            }
        }

        // Check for off-hours activity
        $hour = now()->hour;
        if (($hour >= 22 || $hour <= 6) && $riskScore > 0.3) {
            $indicators[] = 'off_hours_data_access';
            $riskScore += 0.2;
        }

        return [
            'is_threat' => $riskScore > 0.5,
            'threat_type' => self::THREAT_DATA_EXFILTRATION,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze privilege escalation patterns
     */
    protected function analyzePrivilegeEscalation(array $eventData): array
    {
        $indicators = [];
        $riskScore = 0.0;

        // Check for role changes
        if (isset($eventData['action']) && $eventData['action'] === 'updated' &&
            isset($eventData['model_type']) && $eventData['model_type'] === 'App\\Models\\Tenant\\User') {

            $changes = $eventData['changes'] ?? [];
            if (isset($changes['role'])) {
                $indicators[] = 'role_change_detected';
                $riskScore += 0.8;

                // Higher risk if elevation to admin
                $newRole = $changes['role']['new'] ?? '';
                if (in_array($newRole, ['admin', 'super_admin'])) {
                    $indicators[] = 'admin_privilege_escalation';
                    $riskScore += 0.2;
                }
            }
        }

        // Check for admin panel access by non-admins
        if (isset($eventData['url']) && strpos($eventData['url'], 'admin') !== false) {
            $userId = $eventData['user_id'];
            if ($userId) {
                $user = User::find($userId);
                if ($user && !in_array($user->role, ['admin', 'super_admin'])) {
                    $indicators[] = 'unauthorized_admin_access';
                    $riskScore += 0.9;
                }
            }
        }

        // Check for permission modifications
        if (isset($eventData['action']) && strpos($eventData['action'], 'permission') !== false) {
            $indicators[] = 'permission_modification';
            $riskScore += 0.6;
        }

        return [
            'is_threat' => $riskScore > 0.7,
            'threat_type' => self::THREAT_PRIVILEGE_ESCALATION,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze injection attack patterns
     */
    protected function analyzeInjectionAttacks(array $eventData): array
    {
        $indicators = [];
        $riskScore = 0.0;

        // Check for SQL injection patterns in metadata
        $metadata = $eventData['metadata'] ?? [];
        $suspiciousPatterns = [
            'sql_injection' => [
                '/(\b(SELECT|INSERT|UPDATE|DELETE|DROP|CREATE|ALTER|EXEC|UNION)\b)/i',
                '/(\b(OR|AND)\s+\d+\s*=\s*\d+)/i',
                '/(\'|\")(\s*)(OR|AND)(\s*)(\'|\")/i',
            ],
            'xss' => [
                '/<script[^>]*>.*?<\/script>/i',
                '/javascript\s*:/i',
                '/on\w+\s*=/i',
            ],
            'command_injection' => [
                '/(\||;|&|`|\$\()/i',
                '/(wget|curl|nc|netcat)/i',
            ],
        ];

        foreach ($metadata as $key => $value) {
            if (is_string($value)) {
                foreach ($suspiciousPatterns as $attackType => $patterns) {
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $value)) {
                            $indicators[] = "{$attackType}_pattern_detected";
                            $riskScore += 0.8;
                            break 2;
                        }
                    }
                }
            }
        }

        // Check for encoded payloads
        if ($this->hasEncodedPayloads($metadata)) {
            $indicators[] = 'encoded_payload_detected';
            $riskScore += 0.6;
        }

        return [
            'is_threat' => $riskScore > 0.6,
            'threat_type' => self::THREAT_INJECTION_ATTACK,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze DDoS patterns
     */
    protected function analyzeDDoS(array $eventData): array
    {
        $ipAddress = $eventData['ip_address'] ?? null;
        if (!$ipAddress) {
            return ['is_threat' => false];
        }

        $indicators = [];
        $riskScore = 0.0;

        // Check request rate from IP
        $requestRate = $this->getRequestRate($ipAddress);
        if ($requestRate > 100) { // More than 100 requests per minute
            $indicators[] = 'high_request_rate';
            $riskScore += 0.7;
        }

        // Check for distributed attack pattern
        if ($this->isDistributedAttack($ipAddress)) {
            $indicators[] = 'distributed_attack_pattern';
            $riskScore += 0.5;
        }

        // Check for bot-like behavior
        $userAgent = $eventData['user_agent'] ?? '';
        if ($this->isBotUserAgent($userAgent)) {
            $indicators[] = 'bot_user_agent';
            $riskScore += 0.4;
        }

        return [
            'is_threat' => $riskScore > 0.6,
            'threat_type' => self::THREAT_DDOS,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze bot activity patterns
     */
    protected function analyzeBotActivity(array $eventData): array
    {
        $indicators = [];
        $riskScore = 0.0;

        $userAgent = $eventData['user_agent'] ?? '';

        // Check for bot user agents
        if ($this->isBotUserAgent($userAgent)) {
            $indicators[] = 'bot_user_agent';
            $riskScore += 0.6;
        }

        // Check for missing browser headers
        $headers = $eventData['headers'] ?? [];
        if (!isset($headers['Accept']) || !isset($headers['Accept-Language'])) {
            $indicators[] = 'missing_browser_headers';
            $riskScore += 0.3;
        }

        // Check for systematic behavior
        $ipAddress = $eventData['ip_address'] ?? null;
        if ($ipAddress && $this->hasSystematicBehavior($ipAddress)) {
            $indicators[] = 'systematic_behavior';
            $riskScore += 0.4;
        }

        return [
            'is_threat' => $riskScore > 0.5,
            'threat_type' => self::THREAT_BOT_ACTIVITY,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze insider threat patterns
     */
    protected function analyzeInsiderThreat(array $eventData): array
    {
        $userId = $eventData['user_id'] ?? null;
        if (!$userId) {
            return ['is_threat' => false];
        }

        $indicators = [];
        $riskScore = 0.0;

        // Check for unusual data access patterns
        $user = User::find($userId);
        if ($user && $this->hasUnusualDataAccessPattern($userId)) {
            $indicators[] = 'unusual_data_access_pattern';
            $riskScore += 0.5;
        }

        // Check for off-hours activity
        $hour = now()->hour;
        if ($hour >= 22 || $hour <= 6) {
            $indicators[] = 'off_hours_activity';
            $riskScore += 0.3;
        }

        // Check for data export by non-admin
        if (isset($eventData['action']) && strpos($eventData['action'], 'export') !== false) {
            if ($user && !in_array($user->role, ['admin', 'super_admin'])) {
                $indicators[] = 'unauthorized_data_export';
                $riskScore += 0.6;
            }
        }

        // Check for accessing other users' data
        if ($this->isAccessingOtherUsersData($eventData)) {
            $indicators[] = 'accessing_other_users_data';
            $riskScore += 0.7;
        }

        return [
            'is_threat' => $riskScore > 0.6,
            'threat_type' => self::THREAT_INSIDER_THREAT,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Analyze session hijacking patterns
     */
    protected function analyzeSessionHijacking(array $eventData): array
    {
        $sessionId = $eventData['session_id'] ?? null;
        if (!$sessionId) {
            return ['is_threat' => false];
        }

        $indicators = [];
        $riskScore = 0.0;

        // Check for IP address changes within session
        if ($this->hasSessionIpChange($sessionId)) {
            $indicators[] = 'session_ip_change';
            $riskScore += 0.8;
        }

        // Check for user agent changes within session
        if ($this->hasSessionUserAgentChange($sessionId)) {
            $indicators[] = 'session_user_agent_change';
            $riskScore += 0.6;
        }

        // Check for concurrent sessions from different locations
        $userId = $eventData['user_id'] ?? null;
        if ($userId && $this->hasConcurrentSessionsFromDifferentLocations($userId)) {
            $indicators[] = 'concurrent_sessions_different_locations';
            $riskScore += 0.7;
        }

        return [
            'is_threat' => $riskScore > 0.6,
            'threat_type' => self::THREAT_SESSION_HIJACKING,
            'risk_score' => $riskScore,
            'indicators' => $indicators,
        ];
    }

    /**
     * Apply machine learning-based threat scoring
     */
    protected function applyMachineLearningScore(array $eventData, array $threats): float
    {
        // Simplified ML scoring - in production, this would use a trained model
        $features = $this->extractFeatures($eventData);

        $mlScore = 0.0;

        // Feature-based scoring
        if ($features['is_new_ip']) $mlScore += 0.2;
        if ($features['is_off_hours']) $mlScore += 0.1;
        if ($features['high_activity_rate']) $mlScore += 0.3;
        if ($features['suspicious_user_agent']) $mlScore += 0.2;
        if ($features['failed_attempts_before']) $mlScore += 0.3;

        // Combine with existing threat scores
        if (!empty($threats)) {
            $mlScore += 0.2;
        }

        return min(1.0, $mlScore);
    }

    /**
     * Extract features for ML analysis
     */
    protected function extractFeatures(array $eventData): array
    {
        $ipAddress = $eventData['ip_address'] ?? null;
        $userId = $eventData['user_id'] ?? null;

        return [
            'is_new_ip' => $ipAddress ? $this->isNewIpForUser($ipAddress, $userId) : false,
            'is_off_hours' => $this->isOffHours(),
            'high_activity_rate' => $this->hasHighActivityRate($eventData),
            'suspicious_user_agent' => $this->isBotUserAgent($eventData['user_agent'] ?? ''),
            'failed_attempts_before' => $this->hasRecentFailedAttempts($eventData),
        ];
    }

    /**
     * Trigger automated response based on threat analysis
     */
    public function triggerAutomatedResponse(AuditLog $auditLog): void
    {
        $threatType = $this->identifyThreatType($auditLog);
        $riskScore = $auditLog->metadata['threat_score'] ?? 0.0;

        foreach ($this->automatedResponses as $response) {
            if ($this->shouldTriggerResponse($response, $threatType, $riskScore)) {
                $this->executeResponse($response, $auditLog);
            }
        }
    }

    /**
     * Initialize automated response configurations
     */
    protected function initializeAutomatedResponses(): void
    {
        $this->automatedResponses = [
            [
                'name' => 'block_ip',
                'threat_types' => [self::THREAT_BRUTE_FORCE, self::THREAT_DDOS],
                'min_risk_score' => 0.8,
                'action' => 'block_ip_address',
            ],
            [
                'name' => 'lock_account',
                'threat_types' => [self::THREAT_ACCOUNT_TAKEOVER, self::THREAT_BRUTE_FORCE],
                'min_risk_score' => 0.9,
                'action' => 'lock_user_account',
            ],
            [
                'name' => 'rate_limit',
                'threat_types' => [self::THREAT_CREDENTIAL_STUFFING, self::THREAT_BOT_ACTIVITY],
                'min_risk_score' => 0.6,
                'action' => 'apply_rate_limit',
            ],
            [
                'name' => 'require_2fa',
                'threat_types' => [self::THREAT_ACCOUNT_TAKEOVER],
                'min_risk_score' => 0.7,
                'action' => 'force_two_factor',
            ],
        ];
    }

    /**
     * Load threat intelligence data
     */
    protected function loadThreatIntelligence(): void
    {
        // Load known malicious IPs, user agents, etc.
        $this->threatIndicators = [
            'malicious_ips' => Cache::get('threat_intel:malicious_ips', []),
            'malicious_user_agents' => Cache::get('threat_intel:malicious_user_agents', []),
            'tor_exit_nodes' => Cache::get('threat_intel:tor_exit_nodes', []),
            'known_proxies' => Cache::get('threat_intel:known_proxies', []),
        ];
    }

    /**
     * Helper methods for threat analysis
     */

    protected function isDistributedAttack(string $ipAddress): bool
    {
        // Check if this IP is part of a larger distributed attack
        $similarAttacks = Cache::get('distributed_attack_ips', []);
        return in_array($ipAddress, $similarAttacks);
    }

    protected function hasRegularTimingPattern(array $timestamps): bool
    {
        if (count($timestamps) < 3) return false;

        $intervals = [];
        for ($i = 1; $i < count($timestamps); $i++) {
            $intervals[] = Carbon::parse($timestamps[$i])->diffInSeconds(Carbon::parse($timestamps[$i-1]));
        }

        $avgInterval = array_sum($intervals) / count($intervals);
        $variance = 0;
        foreach ($intervals as $interval) {
            $variance += pow($interval - $avgInterval, 2);
        }
        $variance /= count($intervals);
        $stdDev = sqrt($variance);

        // Very regular if standard deviation is low
        return $stdDev < ($avgInterval * 0.1);
    }

    protected function isDifferentCountry(string $currentIp, array $knownIps): bool
    {
        // Simplified geolocation check
        return false; // Would implement real geolocation
    }

    protected function hasImmediatePrivilegeUsage(int $userId): bool
    {
        // Check if user used admin privileges immediately after login
        $adminActions = AuditLog::where('user_id', $userId)
            ->where('category', 'administration')
            ->where('created_at', '>=', now()->subMinutes(5))
            ->exists();

        return $adminActions;
    }

    protected function hasImmediatePasswordChange(int $userId): bool
    {
        return SecurityEvent::where('user_id', $userId)
            ->where('event_type', SecurityEvent::EVENT_PASSWORD_CHANGED)
            ->where('occurred_at', '>=', now()->subMinutes(5))
            ->exists();
    }

    protected function hasEncodedPayloads(array $metadata): bool
    {
        foreach ($metadata as $value) {
            if (is_string($value)) {
                // Check for base64, hex, url encoding
                if (preg_match('/^[A-Za-z0-9+\/]+=*$/', $value) && strlen($value) > 20) {
                    return true;
                }
                if (preg_match('/(%[0-9A-Fa-f]{2}){3,}/', $value)) {
                    return true;
                }
            }
        }
        return false;
    }

    protected function getRequestRate(string $ipAddress): int
    {
        return (int) Cache::get("request_rate:{$ipAddress}", 0);
    }

    protected function isBotUserAgent(string $userAgent): bool
    {
        $botPatterns = ['bot', 'crawler', 'spider', 'scraper', 'curl', 'wget'];
        foreach ($botPatterns as $pattern) {
            if (stripos($userAgent, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    protected function hasSystematicBehavior(string $ipAddress): bool
    {
        // Check for too-regular request patterns
        $recentRequests = Cache::get("request_times:{$ipAddress}", []);
        return count($recentRequests) > 10 && $this->hasRegularTimingPattern($recentRequests);
    }

    protected function hasUnusualDataAccessPattern(int $userId): bool
    {
        $recentAccess = AuditLog::where('user_id', $userId)
            ->where('category', 'data_access')
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $avgAccess = AuditLog::where('user_id', $userId)
            ->where('category', 'data_access')
            ->where('created_at', '>=', now()->subWeek())
            ->count() / 7;

        return $recentAccess > ($avgAccess * 3);
    }

    protected function isAccessingOtherUsersData(array $eventData): bool
    {
        // Check if user is accessing data they shouldn't have access to
        if (isset($eventData['model_type']) && $eventData['model_type'] === 'App\\Models\\Tenant\\User') {
            $accessingUserId = $eventData['user_id'];
            $targetUserId = $eventData['model_id'];

            return $accessingUserId !== $targetUserId;
        }
        return false;
    }

    protected function hasSessionIpChange(string $sessionId): bool
    {
        $ips = AuditLog::where('session_id', $sessionId)
            ->whereNotNull('ip_address')
            ->distinct('ip_address')
            ->pluck('ip_address');

        return $ips->count() > 1;
    }

    protected function hasSessionUserAgentChange(string $sessionId): bool
    {
        $userAgents = AuditLog::where('session_id', $sessionId)
            ->whereNotNull('user_agent')
            ->distinct('user_agent')
            ->pluck('user_agent');

        return $userAgents->count() > 1;
    }

    protected function hasConcurrentSessionsFromDifferentLocations(int $userId): bool
    {
        $recentSessions = AuditLog::where('user_id', $userId)
            ->where('created_at', '>=', now()->subHour())
            ->distinct('ip_address')
            ->pluck('ip_address');

        return $recentSessions->count() > 2;
    }

    protected function isNewIpForUser(?string $ipAddress, ?int $userId): bool
    {
        if (!$ipAddress || !$userId) return false;

        return !AuditLog::where('user_id', $userId)
            ->where('ip_address', $ipAddress)
            ->where('created_at', '>=', now()->subDays(30))
            ->exists();
    }

    protected function isOffHours(): bool
    {
        $hour = now()->hour;
        return $hour >= 22 || $hour <= 6;
    }

    protected function hasHighActivityRate(array $eventData): bool
    {
        $userId = $eventData['user_id'] ?? null;
        if (!$userId) return false;

        $recentActivity = AuditLog::where('user_id', $userId)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->count();

        return $recentActivity > 20;
    }

    protected function hasRecentFailedAttempts(array $eventData): bool
    {
        $email = $eventData['user_email'] ?? null;
        if (!$email) return false;

        return LoginAttempt::where('email', $email)
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->subMinutes(15))
            ->exists();
    }

    protected function calculateConfidence(array $threats, array $indicators): float
    {
        if (empty($threats)) return 0.0;

        $baseConfidence = 0.5;
        $indicatorBonus = count($indicators) * 0.1;
        $threatTypeBonus = count($threats) * 0.2;

        return min(1.0, $baseConfidence + $indicatorBonus + $threatTypeBonus);
    }

    protected function getRecommendedActions(array $threats, float $riskScore): array
    {
        $actions = [];

        if ($riskScore >= 0.9) {
            $actions[] = 'immediate_account_lockdown';
            $actions[] = 'notify_security_team';
        } elseif ($riskScore >= 0.7) {
            $actions[] = 'require_additional_authentication';
            $actions[] = 'increase_monitoring';
        } elseif ($riskScore >= 0.5) {
            $actions[] = 'log_for_review';
            $actions[] = 'apply_rate_limiting';
        }

        return $actions;
    }

    protected function identifyThreatType(AuditLog $auditLog): ?string
    {
        $metadata = $auditLog->metadata ?? [];
        return $metadata['primary_threat'] ?? null;
    }

    protected function shouldTriggerResponse(array $response, ?string $threatType, float $riskScore): bool
    {
        if (!$threatType) return false;

        return in_array($threatType, $response['threat_types']) &&
               $riskScore >= $response['min_risk_score'];
    }

    protected function executeResponse(array $response, AuditLog $auditLog): void
    {
        $action = $response['action'];

        switch ($action) {
            case 'block_ip_address':
                $this->blockIpAddress($auditLog->ip_address);
                break;
            case 'lock_user_account':
                if ($auditLog->user_id) {
                    $this->lockUserAccount($auditLog->user_id);
                }
                break;
            case 'apply_rate_limit':
                $this->applyRateLimit($auditLog->ip_address);
                break;
            case 'force_two_factor':
                if ($auditLog->user_id) {
                    $this->forceTwoFactor($auditLog->user_id);
                }
                break;
        }

        Log::channel('security')->info("Automated response executed", [
            'response' => $response['name'],
            'action' => $action,
            'audit_log_id' => $auditLog->id,
        ]);
    }

    protected function blockIpAddress(string $ipAddress): void
    {
        Cache::put("blocked_ip:{$ipAddress}", true, 3600);
    }

    protected function lockUserAccount(int $userId): void
    {
        User::where('id', $userId)->update(['is_locked' => true]);
    }

    protected function applyRateLimit(string $ipAddress): void
    {
        Cache::put("rate_limited:{$ipAddress}", true, 900);
    }

    protected function forceTwoFactor(int $userId): void
    {
        Cache::put("force_2fa:{$userId}", true, 3600);
    }
}