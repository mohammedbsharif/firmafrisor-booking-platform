<?php

namespace App\Jobs;

use App\Models\Tenant\AuditLog;
use App\Services\Audit\SecurityEventService;
use App\Services\Audit\ThreatDetector;
use App\Services\Audit\ActivityTracker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessAuditEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $auditLogId;

    public function __construct(int $auditLogId)
    {
        $this->auditLogId = $auditLogId;
    }

    /**
     * Execute the job
     */
    public function handle(
        SecurityEventService $securityService,
        ThreatDetector $threatDetector,
        ActivityTracker $activityTracker
    ): void {
        try {
            $auditLog = AuditLog::find($this->auditLogId);

            if (!$auditLog) {
                Log::warning("Audit log not found for processing", ['id' => $this->auditLogId]);
                return;
            }

            // Perform advanced threat analysis
            $this->performThreatAnalysis($auditLog, $threatDetector);

            // Update activity patterns
            $this->updateActivityPatterns($auditLog, $activityTracker);

            // Check for correlation with other events
            $this->checkEventCorrelation($auditLog, $securityService);

            // Perform machine learning analysis
            $this->performMLAnalysis($auditLog);

            // Update risk scores
            $this->updateRiskScores($auditLog);

            // Check compliance requirements
            $this->checkComplianceRequirements($auditLog);

            Log::debug("Audit event processed successfully", ['audit_log_id' => $this->auditLogId]);

        } catch (\Exception $e) {
            Log::error("Failed to process audit event", [
                'audit_log_id' => $this->auditLogId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e; // Re-throw to trigger retry mechanism
        }
    }

    /**
     * Perform threat analysis on the audit event
     */
    protected function performThreatAnalysis(AuditLog $auditLog, ThreatDetector $threatDetector): void
    {
        $eventData = [
            'user_id' => $auditLog->user_id,
            'ip_address' => $auditLog->ip_address,
            'user_agent' => $auditLog->user_agent,
            'action' => $auditLog->action,
            'category' => $auditLog->category,
            'metadata' => $auditLog->metadata,
            'severity' => $auditLog->severity,
        ];

        $threatAnalysis = $threatDetector->analyze($eventData);

        if ($threatAnalysis['is_threat']) {
            // Update audit log with threat information
            $auditLog->update([
                'metadata' => array_merge($auditLog->metadata ?? [], [
                    'threat_analysis' => $threatAnalysis,
                    'is_threat' => true,
                    'threat_score' => $threatAnalysis['score'],
                ]),
                'severity' => $this->escalateSeverityIfNeeded($auditLog->severity, $threatAnalysis['score']),
            ]);

            // Trigger automated response if necessary
            if ($threatAnalysis['score'] >= 0.8) {
                $threatDetector->triggerAutomatedResponse($auditLog);
            }
        }
    }

    /**
     * Update activity patterns for the user
     */
    protected function updateActivityPatterns(AuditLog $auditLog, ActivityTracker $activityTracker): void
    {
        if (!$auditLog->user_id) {
            return;
        }

        $activityData = [
            'category' => $auditLog->category,
            'action' => $auditLog->action,
            'ip_address' => $auditLog->ip_address,
            'user_agent' => $auditLog->user_agent,
            'url' => $auditLog->url,
            'execution_time_ms' => $auditLog->execution_time_ms,
            'severity' => $auditLog->severity,
            'metadata' => $auditLog->metadata,
        ];

        $activityTracker->track($auditLog->user_id, $activityData);
    }

    /**
     * Check for correlation with other events
     */
    protected function checkEventCorrelation(AuditLog $auditLog, SecurityEventService $securityService): void
    {
        // Check for related events in the last hour
        $relatedEvents = AuditLog::where('user_id', $auditLog->user_id)
            ->where('id', '!=', $auditLog->id)
            ->where('created_at', '>=', now()->subHour())
            ->get();

        if ($relatedEvents->count() > 0) {
            $correlationAnalysis = $this->analyzeEventCorrelation($auditLog, $relatedEvents);

            if ($correlationAnalysis['is_suspicious']) {
                $securityService->logSecurityEvent(
                    'correlated_suspicious_activity',
                    $auditLog->user_id,
                    [
                        'primary_event_id' => $auditLog->id,
                        'related_events' => $relatedEvents->pluck('id')->toArray(),
                        'correlation_score' => $correlationAnalysis['score'],
                        'indicators' => $correlationAnalysis['indicators'],
                    ]
                );
            }
        }

        // Check for IP-based correlations
        $this->checkIpCorrelation($auditLog, $securityService);
    }

    /**
     * Analyze correlation between events
     */
    protected function analyzeEventCorrelation(AuditLog $primaryEvent, $relatedEvents): array
    {
        $indicators = [];
        $score = 0.0;

        // Check for rapid succession of different actions
        $uniqueActions = $relatedEvents->pluck('action')->unique()->count();
        if ($uniqueActions > 5) {
            $indicators[] = 'rapid_action_diversity';
            $score += 0.3;
        }

        // Check for privilege escalation patterns
        $hasPrivilegeChanges = $relatedEvents->where('action', 'like', '%privilege%')->count() > 0;
        if ($hasPrivilegeChanges) {
            $indicators[] = 'privilege_escalation_pattern';
            $score += 0.6;
        }

        // Check for data access spikes
        $dataAccessEvents = $relatedEvents->where('category', 'data_access')->count();
        if ($dataAccessEvents > 10) {
            $indicators[] = 'data_access_spike';
            $score += 0.5;
        }

        // Check for error patterns
        $errorEvents = $relatedEvents->where('severity', 'high')->count();
        if ($errorEvents > 3) {
            $indicators[] = 'error_pattern';
            $score += 0.4;
        }

        // Check for off-hours activity
        $offHoursEvents = $relatedEvents->filter(function ($event) {
            $hour = $event->created_at->hour;
            return $hour < 6 || $hour > 22;
        })->count();

        if ($offHoursEvents > 0) {
            $indicators[] = 'off_hours_activity';
            $score += 0.3;
        }

        return [
            'is_suspicious' => $score > 0.5,
            'score' => $score,
            'indicators' => $indicators,
        ];
    }

    /**
     * Check for IP-based correlations
     */
    protected function checkIpCorrelation(AuditLog $auditLog, SecurityEventService $securityService): void
    {
        if (!$auditLog->ip_address) {
            return;
        }

        // Check for multiple users from same IP
        $usersFromSameIp = AuditLog::where('ip_address', $auditLog->ip_address)
            ->where('created_at', '>=', now()->subHour())
            ->distinct('user_id')
            ->count();

        if ($usersFromSameIp > 3) {
            $securityService->logSecurityEvent(
                'multiple_users_same_ip',
                null,
                [
                    'ip_address' => $auditLog->ip_address,
                    'user_count' => $usersFromSameIp,
                    'triggering_event_id' => $auditLog->id,
                ]
            );
        }

        // Check for geographic anomalies
        $this->checkGeographicAnomalies($auditLog, $securityService);
    }

    /**
     * Check for geographic anomalies
     */
    protected function checkGeographicAnomalies(AuditLog $auditLog, SecurityEventService $securityService): void
    {
        // Get user's typical locations
        if (!$auditLog->user_id) {
            return;
        }

        $recentLocations = AuditLog::where('user_id', $auditLog->user_id)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('ip_address')
            ->distinct('ip_address')
            ->pluck('ip_address')
            ->toArray();

        // Check if current IP is new
        if (!in_array($auditLog->ip_address, $recentLocations)) {
            // In a real implementation, you would use geolocation services
            $securityService->logSecurityEvent(
                'new_location_access',
                $auditLog->user_id,
                [
                    'new_ip' => $auditLog->ip_address,
                    'known_ips' => $recentLocations,
                    'triggering_event_id' => $auditLog->id,
                ]
            );
        }
    }

    /**
     * Perform machine learning analysis
     */
    protected function performMLAnalysis(AuditLog $auditLog): void
    {
        // Simplified ML analysis - in production, this would use trained models
        $features = $this->extractMLFeatures($auditLog);
        $anomalyScore = $this->calculateAnomalyScore($features);

        if ($anomalyScore > 0.7) {
            $auditLog->update([
                'metadata' => array_merge($auditLog->metadata ?? [], [
                    'ml_analysis' => [
                        'anomaly_score' => $anomalyScore,
                        'features' => $features,
                        'model_version' => '1.0',
                        'analyzed_at' => now()->toISOString(),
                    ],
                ]),
            ]);
        }
    }

    /**
     * Extract ML features from audit log
     */
    protected function extractMLFeatures(AuditLog $auditLog): array
    {
        return [
            'hour_of_day' => $auditLog->created_at->hour,
            'day_of_week' => $auditLog->created_at->dayOfWeek,
            'execution_time_ms' => $auditLog->execution_time_ms ?? 0,
            'memory_usage_mb' => $auditLog->memory_usage_mb ?? 0,
            'is_new_ip' => $this->isNewIpForUser($auditLog),
            'is_sensitive_action' => $auditLog->is_sensitive,
            'severity_numeric' => $this->severityToNumeric($auditLog->severity),
            'category_encoded' => $this->categoryToNumeric($auditLog->category),
        ];
    }

    /**
     * Calculate anomaly score using simplified ML logic
     */
    protected function calculateAnomalyScore(array $features): float
    {
        $score = 0.0;

        // Time-based anomalies
        if ($features['hour_of_day'] < 6 || $features['hour_of_day'] > 22) {
            $score += 0.2;
        }

        // Performance anomalies
        if ($features['execution_time_ms'] > 5000) {
            $score += 0.3;
        }

        // IP anomalies
        if ($features['is_new_ip']) {
            $score += 0.4;
        }

        // Sensitivity anomalies
        if ($features['is_sensitive_action'] && $features['hour_of_day'] < 6) {
            $score += 0.5;
        }

        return min(1.0, $score);
    }

    /**
     * Update risk scores
     */
    protected function updateRiskScores(AuditLog $auditLog): void
    {
        if (!$auditLog->user_id) {
            return;
        }

        // Calculate user risk score based on recent activity
        $userRiskScore = $this->calculateUserRiskScore($auditLog->user_id);

        // Update user profile with new risk score
        \Illuminate\Support\Facades\Cache::put(
            "user_risk_score:{$auditLog->user_id}",
            $userRiskScore,
            86400 // 24 hours
        );

        // Log high-risk users
        if ($userRiskScore > 0.8) {
            Log::channel('security')->warning("High-risk user detected", [
                'user_id' => $auditLog->user_id,
                'risk_score' => $userRiskScore,
                'triggering_event_id' => $auditLog->id,
            ]);
        }
    }

    /**
     * Calculate user risk score
     */
    protected function calculateUserRiskScore(int $userId): float
    {
        $recentEvents = AuditLog::where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays(7))
            ->get();

        if ($recentEvents->isEmpty()) {
            return 0.0;
        }

        $riskFactors = [
            'failed_logins' => $recentEvents->where('action', 'login_failed')->count() * 0.1,
            'security_events' => $recentEvents->where('category', 'security')->count() * 0.2,
            'data_exports' => $recentEvents->where('action', 'like', '%export%')->count() * 0.15,
            'off_hours_activity' => $recentEvents->filter(function ($event) {
                $hour = $event->created_at->hour;
                return $hour < 6 || $hour > 22;
            })->count() * 0.1,
            'privilege_changes' => $recentEvents->where('action', 'like', '%privilege%')->count() * 0.3,
        ];

        return min(1.0, array_sum($riskFactors));
    }

    /**
     * Check compliance requirements
     */
    protected function checkComplianceRequirements(AuditLog $auditLog): void
    {
        // GDPR compliance checks
        if ($auditLog->gdpr_relevant) {
            $this->checkGdprCompliance($auditLog);
        }

        // PCI compliance checks (if applicable)
        if ($this->isPciRelevant($auditLog)) {
            $this->checkPciCompliance($auditLog);
        }

        // SOX compliance checks (if applicable)
        if ($this->isSoxRelevant($auditLog)) {
            $this->checkSoxCompliance($auditLog);
        }
    }

    /**
     * Check GDPR compliance
     */
    protected function checkGdprCompliance(AuditLog $auditLog): void
    {
        // Check if data processing has legal basis
        if (!$auditLog->legal_basis) {
            Log::channel('compliance')->warning("GDPR event without legal basis", [
                'audit_log_id' => $auditLog->id,
                'action' => $auditLog->action,
                'user_id' => $auditLog->user_id,
            ]);
        }

        // Check for excessive data access
        if ($auditLog->category === 'data_access' && $auditLog->user_id) {
            $recentDataAccess = AuditLog::where('user_id', $auditLog->user_id)
                ->where('category', 'data_access')
                ->where('created_at', '>=', now()->subDay())
                ->count();

            if ($recentDataAccess > 50) {
                Log::channel('compliance')->warning("Excessive GDPR data access", [
                    'user_id' => $auditLog->user_id,
                    'access_count' => $recentDataAccess,
                    'triggering_event_id' => $auditLog->id,
                ]);
            }
        }
    }

    /**
     * Helper methods
     */

    protected function escalateSeverityIfNeeded(string $currentSeverity, float $threatScore): string
    {
        if ($threatScore >= 0.9) return 'critical';
        if ($threatScore >= 0.7) return 'high';
        if ($threatScore >= 0.5) return 'medium';

        return $currentSeverity;
    }

    protected function isNewIpForUser(AuditLog $auditLog): bool
    {
        if (!$auditLog->user_id || !$auditLog->ip_address) {
            return false;
        }

        return !AuditLog::where('user_id', $auditLog->user_id)
            ->where('ip_address', $auditLog->ip_address)
            ->where('created_at', '>=', now()->subDays(30))
            ->exists();
    }

    protected function severityToNumeric(string $severity): float
    {
        return match($severity) {
            'critical' => 1.0,
            'high' => 0.8,
            'medium' => 0.6,
            'low' => 0.4,
            'info' => 0.2,
            default => 0.0,
        };
    }

    protected function categoryToNumeric(string $category): float
    {
        return match($category) {
            'security' => 1.0,
            'administration' => 0.9,
            'data_access' => 0.8,
            'authentication' => 0.7,
            'authorization' => 0.6,
            'booking' => 0.4,
            'system' => 0.2,
            default => 0.0,
        };
    }

    protected function isPciRelevant(AuditLog $auditLog): bool
    {
        // Check if event involves payment data
        return str_contains(strtolower($auditLog->action), 'payment') ||
               str_contains(strtolower($auditLog->description), 'payment') ||
               isset($auditLog->metadata['payment_data']);
    }

    protected function isSoxRelevant(AuditLog $auditLog): bool
    {
        // Check if event involves financial controls
        return $auditLog->category === 'administration' &&
               (str_contains(strtolower($auditLog->action), 'financial') ||
                str_contains(strtolower($auditLog->action), 'reporting'));
    }

    protected function checkPciCompliance(AuditLog $auditLog): void
    {
        Log::channel('compliance')->info("PCI relevant event processed", [
            'audit_log_id' => $auditLog->id,
            'action' => $auditLog->action,
        ]);
    }

    protected function checkSoxCompliance(AuditLog $auditLog): void
    {
        Log::channel('compliance')->info("SOX relevant event processed", [
            'audit_log_id' => $auditLog->id,
            'action' => $auditLog->action,
        ]);
    }

    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Audit event processing job failed", [
            'audit_log_id' => $this->auditLogId,
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
        ]);
    }
}