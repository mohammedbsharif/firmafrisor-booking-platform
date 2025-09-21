<?php

namespace App\Services\Audit;

use App\Models\Tenant\User;
use App\Models\Tenant\AuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Carbon\Carbon;

class ActivityTracker
{
    // Activity patterns
    const PATTERN_NORMAL = 'normal';
    const PATTERN_SUSPICIOUS = 'suspicious';
    const PATTERN_ANOMALOUS = 'anomalous';
    const PATTERN_MALICIOUS = 'malicious';

    // Activity types
    const ACTIVITY_LOGIN = 'login';
    const ACTIVITY_PAGE_VIEW = 'page_view';
    const ACTIVITY_DATA_ACCESS = 'data_access';
    const ACTIVITY_FORM_SUBMISSION = 'form_submission';
    const ACTIVITY_API_CALL = 'api_call';
    const ACTIVITY_DOWNLOAD = 'download';
    const ACTIVITY_CONFIGURATION_CHANGE = 'configuration_change';

    protected array $userProfiles = [];
    protected array $sessionContext = [];

    /**
     * Track user activity with behavioral analysis
     */
    public function track(int $userId, array $activityData): void
    {
        $activity = $this->enrichActivityData($userId, $activityData);

        // Store activity in real-time cache
        $this->storeActivityInCache($userId, $activity);

        // Analyze behavioral patterns
        $behaviorAnalysis = $this->analyzeBehavior($userId, $activity);

        // Update user profile
        $this->updateUserProfile($userId, $activity, $behaviorAnalysis);

        // Check for anomalies
        if ($behaviorAnalysis['is_anomalous']) {
            $this->handleAnomalousActivity($userId, $activity, $behaviorAnalysis);
        }

        // Store in persistent storage (async)
        $this->queueForPersistentStorage($userId, $activity, $behaviorAnalysis);
    }

    /**
     * Enrich activity data with context
     */
    protected function enrichActivityData(int $userId, array $activityData): array
    {
        $request = request();

        return array_merge($activityData, [
            'user_id' => $userId,
            'timestamp' => now()->toISOString(),
            'session_id' => session()->getId(),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'url' => $request?->fullUrl(),
            'referer' => $request?->header('referer'),
            'device_fingerprint' => $this->generateDeviceFingerprint($request),
            'activity_type' => $this->detectActivityType($activityData),
            'context' => $this->getSessionContext(),
        ]);
    }

    /**
     * Store activity in Redis for real-time analysis
     */
    protected function storeActivityInCache(int $userId, array $activity): void
    {
        $key = "user_activity:{$userId}";
        $ttl = 3600; // 1 hour

        // Get current activities
        $activities = json_decode(Cache::get($key, '[]'), true);

        // Add new activity
        $activities[] = $activity;

        // Keep only last 100 activities for performance
        if (count($activities) > 100) {
            $activities = array_slice($activities, -100);
        }

        Cache::put($key, json_encode($activities), $ttl);

        // Also store in Redis for real-time analysis
        if (extension_loaded('redis')) {
            $redisKey = "activity_stream:{$userId}";
            Redis::lpush($redisKey, json_encode($activity));
            Redis::ltrim($redisKey, 0, 99); // Keep last 100
            Redis::expire($redisKey, $ttl);
        }
    }

    /**
     * Analyze user behavior patterns
     */
    protected function analyzeBehavior(int $userId, array $activity): array
    {
        $userProfile = $this->getUserProfile($userId);
        $recentActivities = $this->getRecentActivities($userId, 24); // Last 24 hours

        $analysis = [
            'is_anomalous' => false,
            'anomaly_score' => 0.0,
            'pattern' => self::PATTERN_NORMAL,
            'indicators' => [],
            'risk_factors' => [],
        ];

        // Time-based analysis
        $timeAnalysis = $this->analyzeTimePatterns($userId, $activity, $recentActivities);
        if ($timeAnalysis['is_anomalous']) {
            $analysis['is_anomalous'] = true;
            $analysis['anomaly_score'] += $timeAnalysis['score'];
            $analysis['indicators'][] = 'unusual_time_pattern';
        }

        // Volume analysis
        $volumeAnalysis = $this->analyzeActivityVolume($userId, $recentActivities);
        if ($volumeAnalysis['is_anomalous']) {
            $analysis['is_anomalous'] = true;
            $analysis['anomaly_score'] += $volumeAnalysis['score'];
            $analysis['indicators'][] = 'unusual_activity_volume';
        }

        // Location analysis
        $locationAnalysis = $this->analyzeLocationPatterns($userId, $activity);
        if ($locationAnalysis['is_anomalous']) {
            $analysis['is_anomalous'] = true;
            $analysis['anomaly_score'] += $locationAnalysis['score'];
            $analysis['indicators'][] = 'unusual_location';
        }

        // Device analysis
        $deviceAnalysis = $this->analyzeDevicePatterns($userId, $activity);
        if ($deviceAnalysis['is_anomalous']) {
            $analysis['is_anomalous'] = true;
            $analysis['anomaly_score'] += $deviceAnalysis['score'];
            $analysis['indicators'][] = 'unusual_device';
        }

        // Behavioral sequence analysis
        $sequenceAnalysis = $this->analyzeActionSequences($userId, $recentActivities);
        if ($sequenceAnalysis['is_anomalous']) {
            $analysis['is_anomalous'] = true;
            $analysis['anomaly_score'] += $sequenceAnalysis['score'];
            $analysis['indicators'][] = 'unusual_action_sequence';
        }

        // Data access pattern analysis
        $dataAccessAnalysis = $this->analyzeDataAccessPatterns($userId, $activity, $recentActivities);
        if ($dataAccessAnalysis['is_anomalous']) {
            $analysis['is_anomalous'] = true;
            $analysis['anomaly_score'] += $dataAccessAnalysis['score'];
            $analysis['indicators'][] = 'unusual_data_access';
        }

        // Determine pattern classification
        $analysis['pattern'] = $this->classifyPattern($analysis['anomaly_score']);

        return $analysis;
    }

    /**
     * Analyze time-based patterns
     */
    protected function analyzeTimePatterns(int $userId, array $activity, array $recentActivities): array
    {
        $userProfile = $this->getUserProfile($userId);
        $currentHour = now()->hour;

        // Get user's typical active hours
        $typicalHours = $userProfile['typical_hours'] ?? [];

        // Check if current activity is outside typical hours
        $isOutsideTypicalHours = !empty($typicalHours) && !in_array($currentHour, $typicalHours);

        // Check for activity during suspicious hours (late night/early morning)
        $isSuspiciousHour = $currentHour >= 0 && $currentHour <= 5;

        // Check for rapid consecutive activities
        $rapidActivity = $this->detectRapidActivity($recentActivities);

        $anomalyScore = 0.0;

        if ($isOutsideTypicalHours) $anomalyScore += 0.3;
        if ($isSuspiciousHour) $anomalyScore += 0.2;
        if ($rapidActivity) $anomalyScore += 0.4;

        return [
            'is_anomalous' => $anomalyScore > 0.5,
            'score' => $anomalyScore,
            'factors' => [
                'outside_typical_hours' => $isOutsideTypicalHours,
                'suspicious_hour' => $isSuspiciousHour,
                'rapid_activity' => $rapidActivity,
            ],
        ];
    }

    /**
     * Analyze activity volume patterns
     */
    protected function analyzeActivityVolume(int $userId, array $recentActivities): array
    {
        $userProfile = $this->getUserProfile($userId);

        $currentHourActivity = count(array_filter($recentActivities, function ($activity) {
            return Carbon::parse($activity['timestamp'])->isAfter(now()->subHour());
        }));

        $averageHourlyActivity = $userProfile['average_hourly_activity'] ?? 5;

        // Calculate volume anomaly
        $volumeRatio = $averageHourlyActivity > 0 ? $currentHourActivity / $averageHourlyActivity : 1;

        $anomalyScore = 0.0;

        // Significantly higher than normal
        if ($volumeRatio > 3) $anomalyScore += 0.6;
        elseif ($volumeRatio > 2) $anomalyScore += 0.4;

        // Also check for burst patterns
        $burstActivity = $this->detectBurstActivity($recentActivities);
        if ($burstActivity) $anomalyScore += 0.3;

        return [
            'is_anomalous' => $anomalyScore > 0.4,
            'score' => $anomalyScore,
            'factors' => [
                'volume_ratio' => $volumeRatio,
                'current_activity' => $currentHourActivity,
                'average_activity' => $averageHourlyActivity,
                'burst_pattern' => $burstActivity,
            ],
        ];
    }

    /**
     * Analyze location patterns
     */
    protected function analyzeLocationPatterns(int $userId, array $activity): array
    {
        $userProfile = $this->getUserProfile($userId);
        $currentIp = $activity['ip_address'];

        $knownIps = $userProfile['known_ips'] ?? [];
        $knownCountries = $userProfile['known_countries'] ?? [];

        $isNewIp = !in_array($currentIp, $knownIps);

        // Get geolocation (simplified)
        $currentLocation = $this->getLocationFromIp($currentIp);
        $isNewCountry = !in_array($currentLocation['country'], $knownCountries);

        // Check for VPN/Proxy usage
        $isVpnProxy = $this->detectVpnProxy($currentIp);

        $anomalyScore = 0.0;

        if ($isNewIp && count($knownIps) > 5) $anomalyScore += 0.3;
        if ($isNewCountry && count($knownCountries) > 0) $anomalyScore += 0.5;
        if ($isVpnProxy) $anomalyScore += 0.4;

        return [
            'is_anomalous' => $anomalyScore > 0.4,
            'score' => $anomalyScore,
            'factors' => [
                'new_ip' => $isNewIp,
                'new_country' => $isNewCountry,
                'vpn_proxy' => $isVpnProxy,
                'location' => $currentLocation,
            ],
        ];
    }

    /**
     * Analyze device patterns
     */
    protected function analyzeDevicePatterns(int $userId, array $activity): array
    {
        $userProfile = $this->getUserProfile($userId);
        $currentFingerprint = $activity['device_fingerprint'];

        $knownDevices = $userProfile['known_devices'] ?? [];
        $isNewDevice = !in_array($currentFingerprint, $knownDevices);

        // Analyze user agent
        $userAgent = $activity['user_agent'];
        $isSuspiciousUserAgent = $this->detectSuspiciousUserAgent($userAgent);

        $anomalyScore = 0.0;

        if ($isNewDevice && count($knownDevices) > 3) $anomalyScore += 0.4;
        if ($isSuspiciousUserAgent) $anomalyScore += 0.6;

        return [
            'is_anomalous' => $anomalyScore > 0.5,
            'score' => $anomalyScore,
            'factors' => [
                'new_device' => $isNewDevice,
                'suspicious_user_agent' => $isSuspiciousUserAgent,
                'device_fingerprint' => $currentFingerprint,
            ],
        ];
    }

    /**
     * Analyze action sequences for unusual patterns
     */
    protected function analyzeActionSequences(int $userId, array $recentActivities): array
    {
        // Get last 10 activities for sequence analysis
        $lastActivities = array_slice($recentActivities, -10);

        // Check for repetitive patterns
        $repetitivePattern = $this->detectRepetitivePattern($lastActivities);

        // Check for data harvesting patterns
        $harvestingPattern = $this->detectDataHarvestingPattern($lastActivities);

        // Check for privilege escalation attempts
        $escalationPattern = $this->detectEscalationPattern($lastActivities);

        $anomalyScore = 0.0;

        if ($repetitivePattern) $anomalyScore += 0.4;
        if ($harvestingPattern) $anomalyScore += 0.7;
        if ($escalationPattern) $anomalyScore += 0.8;

        return [
            'is_anomalous' => $anomalyScore > 0.5,
            'score' => $anomalyScore,
            'factors' => [
                'repetitive_pattern' => $repetitivePattern,
                'harvesting_pattern' => $harvestingPattern,
                'escalation_pattern' => $escalationPattern,
            ],
        ];
    }

    /**
     * Analyze data access patterns
     */
    protected function analyzeDataAccessPatterns(int $userId, array $activity, array $recentActivities): array
    {
        // Filter data access activities
        $dataAccessActivities = array_filter($recentActivities, function ($act) {
            return isset($act['category']) && $act['category'] === 'data_access';
        });

        // Check for excessive customer data access
        $customerDataAccess = count(array_filter($dataAccessActivities, function ($act) {
            return isset($act['metadata']['data_type']) && $act['metadata']['data_type'] === 'customer';
        }));

        // Check for bulk data exports
        $bulkExports = count(array_filter($dataAccessActivities, function ($act) {
            return isset($act['action']) && strpos($act['action'], 'export') !== false;
        }));

        // Check for access to sensitive fields
        $sensitiveAccess = $this->detectSensitiveFieldAccess($dataAccessActivities);

        $anomalyScore = 0.0;

        if ($customerDataAccess > 20) $anomalyScore += 0.5; // More than 20 customer records accessed
        if ($bulkExports > 2) $anomalyScore += 0.7; // More than 2 bulk exports
        if ($sensitiveAccess) $anomalyScore += 0.6;

        return [
            'is_anomalous' => $anomalyScore > 0.5,
            'score' => $anomalyScore,
            'factors' => [
                'customer_data_access' => $customerDataAccess,
                'bulk_exports' => $bulkExports,
                'sensitive_access' => $sensitiveAccess,
            ],
        ];
    }

    /**
     * Update user behavioral profile
     */
    protected function updateUserProfile(int $userId, array $activity, array $behaviorAnalysis): void
    {
        $profile = $this->getUserProfile($userId);

        // Update typical hours
        $currentHour = now()->hour;
        $typicalHours = $profile['typical_hours'] ?? [];
        if (!in_array($currentHour, $typicalHours)) {
            $typicalHours[] = $currentHour;
            $profile['typical_hours'] = array_unique($typicalHours);
        }

        // Update known IPs
        $knownIps = $profile['known_ips'] ?? [];
        if (!in_array($activity['ip_address'], $knownIps)) {
            $knownIps[] = $activity['ip_address'];
            $profile['known_ips'] = array_slice(array_unique($knownIps), -20); // Keep last 20
        }

        // Update known devices
        $knownDevices = $profile['known_devices'] ?? [];
        if (!in_array($activity['device_fingerprint'], $knownDevices)) {
            $knownDevices[] = $activity['device_fingerprint'];
            $profile['known_devices'] = array_slice(array_unique($knownDevices), -10); // Keep last 10
        }

        // Update activity statistics
        $profile['total_activities'] = ($profile['total_activities'] ?? 0) + 1;
        $profile['last_activity'] = $activity['timestamp'];

        // Calculate average hourly activity (rolling average)
        $profile['average_hourly_activity'] = $this->calculateAverageHourlyActivity($userId, $profile);

        // Store updated profile
        Cache::put("user_profile:{$userId}", $profile, 86400 * 7); // 7 days
    }

    /**
     * Get user behavioral profile
     */
    protected function getUserProfile(int $userId): array
    {
        if (!isset($this->userProfiles[$userId])) {
            $this->userProfiles[$userId] = Cache::get("user_profile:{$userId}", []);
        }

        return $this->userProfiles[$userId];
    }

    /**
     * Get recent activities from cache
     */
    protected function getRecentActivities(int $userId, int $hours = 24): array
    {
        $key = "user_activity:{$userId}";
        $activities = json_decode(Cache::get($key, '[]'), true);

        $cutoff = now()->subHours($hours);

        return array_filter($activities, function ($activity) use ($cutoff) {
            return Carbon::parse($activity['timestamp'])->isAfter($cutoff);
        });
    }

    /**
     * Handle anomalous activity
     */
    protected function handleAnomalousActivity(int $userId, array $activity, array $behaviorAnalysis): void
    {
        // Log the anomaly
        AuditLog::create([
            'user_id' => $userId,
            'category' => 'security',
            'action' => 'anomalous_behavior_detected',
            'description' => 'Anomalous user behavior detected',
            'severity' => $this->mapAnomalyScoreToSeverity($behaviorAnalysis['anomaly_score']),
            'metadata' => [
                'anomaly_score' => $behaviorAnalysis['anomaly_score'],
                'indicators' => $behaviorAnalysis['indicators'],
                'pattern' => $behaviorAnalysis['pattern'],
                'activity' => $activity,
            ],
            'ip_address' => $activity['ip_address'],
            'user_agent' => $activity['user_agent'],
            'is_sensitive' => true,
            'requires_notification' => $behaviorAnalysis['anomaly_score'] > 0.7,
            'created_at' => now(),
        ]);

        // Trigger automated responses based on severity
        if ($behaviorAnalysis['anomaly_score'] > 0.8) {
            $this->triggerHighSeverityResponse($userId, $behaviorAnalysis);
        } elseif ($behaviorAnalysis['anomaly_score'] > 0.6) {
            $this->triggerMediumSeverityResponse($userId, $behaviorAnalysis);
        }
    }

    /**
     * Generate device fingerprint
     */
    protected function generateDeviceFingerprint($request): string
    {
        if (!$request) return 'unknown';

        $components = [
            $request->userAgent(),
            $request->header('Accept-Language'),
            $request->header('Accept-Encoding'),
            $request->header('Accept'),
        ];

        return hash('sha256', implode('|', array_filter($components)));
    }

    /**
     * Detect activity type from data
     */
    protected function detectActivityType(array $activityData): string
    {
        if (isset($activityData['action'])) {
            if (strpos($activityData['action'], 'login') !== false) return self::ACTIVITY_LOGIN;
            if (strpos($activityData['action'], 'export') !== false) return self::ACTIVITY_DOWNLOAD;
            if (strpos($activityData['action'], 'created') !== false) return self::ACTIVITY_FORM_SUBMISSION;
            if (strpos($activityData['action'], 'viewed') !== false) return self::ACTIVITY_PAGE_VIEW;
        }

        if (isset($activityData['url'])) {
            if (strpos($activityData['url'], 'api/') !== false) return self::ACTIVITY_API_CALL;
        }

        return 'unknown';
    }

    /**
     * Get session context
     */
    protected function getSessionContext(): array
    {
        if (empty($this->sessionContext)) {
            $this->sessionContext = [
                'session_duration' => $this->calculateSessionDuration(),
                'pages_visited' => session('pages_visited', 0),
                'forms_submitted' => session('forms_submitted', 0),
                'api_calls_made' => session('api_calls_made', 0),
            ];
        }

        return $this->sessionContext;
    }

    /**
     * Additional helper methods
     */

    protected function detectRapidActivity(array $activities): bool
    {
        if (count($activities) < 5) return false;

        $lastFive = array_slice($activities, -5);
        $timeSpan = Carbon::parse(end($lastFive)['timestamp'])
            ->diffInSeconds(Carbon::parse(reset($lastFive)['timestamp']));

        return $timeSpan < 30; // 5 activities in less than 30 seconds
    }

    protected function detectBurstActivity(array $activities): bool
    {
        $lastHour = array_filter($activities, function ($activity) {
            return Carbon::parse($activity['timestamp'])->isAfter(now()->subHour());
        });

        // Check for bursts (more than 10 activities in 5 minutes)
        $fiveMinutes = array_filter($lastHour, function ($activity) {
            return Carbon::parse($activity['timestamp'])->isAfter(now()->subMinutes(5));
        });

        return count($fiveMinutes) > 10;
    }

    protected function getLocationFromIp(string $ip): array
    {
        // Simplified geolocation - in production, use a real service
        return ['country' => 'Unknown', 'city' => 'Unknown'];
    }

    protected function detectVpnProxy(string $ip): bool
    {
        // Simplified VPN/Proxy detection - in production, use a real service
        return false;
    }

    protected function detectSuspiciousUserAgent(string $userAgent): bool
    {
        $suspiciousPatterns = [
            'curl', 'wget', 'python', 'bot', 'crawler', 'scanner'
        ];

        foreach ($suspiciousPatterns as $pattern) {
            if (stripos($userAgent, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function detectRepetitivePattern(array $activities): bool
    {
        if (count($activities) < 5) return false;

        $actions = array_column($activities, 'action');
        $uniqueActions = array_unique($actions);

        // If more than 80% of actions are the same
        return count($uniqueActions) / count($actions) < 0.2;
    }

    protected function detectDataHarvestingPattern(array $activities): bool
    {
        $dataAccessCount = count(array_filter($activities, function ($activity) {
            return isset($activity['category']) && $activity['category'] === 'data_access';
        }));

        return $dataAccessCount > (count($activities) * 0.8); // More than 80% data access
    }

    protected function detectEscalationPattern(array $activities): bool
    {
        return count(array_filter($activities, function ($activity) {
            return isset($activity['action']) &&
                   (strpos($activity['action'], 'privilege') !== false ||
                    strpos($activity['action'], 'admin') !== false);
        })) > 0;
    }

    protected function detectSensitiveFieldAccess(array $activities): bool
    {
        $sensitiveFields = ['password', 'ssn', 'credit_card', 'bank_account'];

        foreach ($activities as $activity) {
            if (isset($activity['metadata']['fields'])) {
                foreach ($activity['metadata']['fields'] as $field) {
                    if (in_array(strtolower($field), $sensitiveFields)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    protected function calculateAverageHourlyActivity(int $userId, array $profile): float
    {
        // Simplified calculation - in production, use more sophisticated analytics
        $totalActivities = $profile['total_activities'] ?? 1;
        $daysSinceFirstActivity = 7; // Simplified

        return $totalActivities / ($daysSinceFirstActivity * 24);
    }

    protected function calculateSessionDuration(): int
    {
        $sessionStart = session('session_start', now()->timestamp);
        return now()->timestamp - $sessionStart;
    }

    protected function classifyPattern(float $anomalyScore): string
    {
        if ($anomalyScore >= 0.8) return self::PATTERN_MALICIOUS;
        if ($anomalyScore >= 0.6) return self::PATTERN_ANOMALOUS;
        if ($anomalyScore >= 0.4) return self::PATTERN_SUSPICIOUS;

        return self::PATTERN_NORMAL;
    }

    protected function mapAnomalyScoreToSeverity(float $score): string
    {
        if ($score >= 0.8) return 'critical';
        if ($score >= 0.6) return 'high';
        if ($score >= 0.4) return 'medium';

        return 'low';
    }

    protected function triggerHighSeverityResponse(int $userId, array $analysis): void
    {
        // Force re-authentication
        Cache::put("force_reauth:{$userId}", true, 3600);

        // Increase monitoring
        Cache::put("enhanced_monitoring:{$userId}", true, 86400);

        // Notify administrators
        // Implement notification logic
    }

    protected function triggerMediumSeverityResponse(int $userId, array $analysis): void
    {
        // Increase monitoring duration
        Cache::put("enhanced_monitoring:{$userId}", true, 43200); // 12 hours

        // Log for review
        Cache::put("review_required:{$userId}", $analysis, 86400);
    }

    protected function queueForPersistentStorage(int $userId, array $activity, array $analysis): void
    {
        // Queue job for persistent storage to avoid blocking requests
        \Illuminate\Support\Facades\Queue::push(new \App\Jobs\StoreUserActivity([
            'user_id' => $userId,
            'activity' => $activity,
            'analysis' => $analysis,
        ]));
    }
}