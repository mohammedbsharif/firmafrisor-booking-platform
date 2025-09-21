<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use App\Models\Admin\PerformanceAlert;
use App\Notifications\PerformanceAlertNotification;
use Carbon\Carbon;

/**
 * Alert management service for handling performance alerts,
 * escalation rules, and notification delivery
 */
class AlertManager
{
    // Alert severity levels
    const SEVERITY_LOW = 'low';
    const SEVERITY_MEDIUM = 'medium';
    const SEVERITY_HIGH = 'high';
    const SEVERITY_CRITICAL = 'critical';

    // Alert states
    const STATE_OPEN = 'open';
    const STATE_ACKNOWLEDGED = 'acknowledged';
    const STATE_RESOLVED = 'resolved';
    const STATE_SUPPRESSED = 'suppressed';

    // Escalation timeouts (minutes)
    const ESCALATION_TIMEOUTS = [
        self::SEVERITY_LOW => 60,
        self::SEVERITY_MEDIUM => 30,
        self::SEVERITY_HIGH => 15,
        self::SEVERITY_CRITICAL => 5
    ];

    // Rate limiting
    const RATE_LIMIT_WINDOW = 300; // 5 minutes
    const MAX_ALERTS_PER_TYPE = 5;

    /**
     * Process a new performance alert
     */
    public function processAlert(array $alertData): void
    {
        try {
            // Check rate limiting
            if ($this->isRateLimited($alertData['type'])) {
                Log::debug('Alert rate limited', [
                    'type' => $alertData['type'],
                    'data' => $alertData['data']
                ]);
                return;
            }

            // Check if alert already exists (deduplication)
            $existingAlert = $this->findExistingAlert($alertData);
            if ($existingAlert) {
                $this->updateExistingAlert($existingAlert, $alertData);
                return;
            }

            // Create new alert
            $alert = $this->createAlert($alertData);

            // Send notifications
            $this->sendNotifications($alert);

            // Schedule escalation if needed
            $this->scheduleEscalation($alert);

            Log::info('Performance alert processed', [
                'alert_id' => $alert->id,
                'type' => $alert->type,
                'severity' => $alert->severity
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to process performance alert', [
                'error' => $e->getMessage(),
                'alert_data' => $alertData
            ]);
        }
    }

    /**
     * Get active alerts
     */
    public function getActiveAlerts(): array
    {
        try {
            $alerts = PerformanceAlert::where('state', self::STATE_OPEN)
                ->orWhere('state', self::STATE_ACKNOWLEDGED)
                ->orderBy('severity_weight', 'desc')
                ->orderBy('created_at', 'desc')
                ->get();

            return $alerts->map(function($alert) {
                return [
                    'id' => $alert->id,
                    'type' => $alert->type,
                    'severity' => $alert->severity,
                    'state' => $alert->state,
                    'message' => $alert->message,
                    'data' => $alert->data,
                    'created_at' => $alert->created_at->toISOString(),
                    'updated_at' => $alert->updated_at->toISOString(),
                    'acknowledged_at' => $alert->acknowledged_at?->toISOString(),
                    'acknowledged_by' => $alert->acknowledged_by
                ];
            })->toArray();

        } catch (\Exception $e) {
            Log::error('Failed to get active alerts', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Acknowledge an alert
     */
    public function acknowledgeAlert(int $alertId, ?int $userId = null): bool
    {
        try {
            $alert = PerformanceAlert::findOrFail($alertId);

            if ($alert->state === self::STATE_RESOLVED) {
                return false;
            }

            $alert->update([
                'state' => self::STATE_ACKNOWLEDGED,
                'acknowledged_at' => now(),
                'acknowledged_by' => $userId ?? auth()->id()
            ]);

            Log::info('Alert acknowledged', [
                'alert_id' => $alertId,
                'acknowledged_by' => $userId ?? auth()->id()
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to acknowledge alert', [
                'alert_id' => $alertId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Resolve an alert
     */
    public function resolveAlert(int $alertId, ?int $userId = null, ?string $resolution = null): bool
    {
        try {
            $alert = PerformanceAlert::findOrFail($alertId);

            $alert->update([
                'state' => self::STATE_RESOLVED,
                'resolved_at' => now(),
                'resolved_by' => $userId ?? auth()->id(),
                'resolution' => $resolution
            ]);

            Log::info('Alert resolved', [
                'alert_id' => $alertId,
                'resolved_by' => $userId ?? auth()->id(),
                'resolution' => $resolution
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to resolve alert', [
                'alert_id' => $alertId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Auto-resolve alerts based on improved conditions
     */
    public function autoResolveAlerts(): void
    {
        try {
            $openAlerts = PerformanceAlert::where('state', self::STATE_OPEN)
                ->orWhere('state', self::STATE_ACKNOWLEDGED)
                ->get();

            foreach ($openAlerts as $alert) {
                if ($this->shouldAutoResolve($alert)) {
                    $this->resolveAlert(
                        $alert->id,
                        null,
                        'Auto-resolved: conditions improved'
                    );
                }
            }

        } catch (\Exception $e) {
            Log::error('Failed to auto-resolve alerts', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get alert statistics
     */
    public function getAlertStatistics(int $days = 7): array
    {
        try {
            $startDate = now()->subDays($days);

            $totalAlerts = PerformanceAlert::where('created_at', '>=', $startDate)->count();

            $alertsByType = PerformanceAlert::select('type', DB::raw('count(*) as count'))
                ->where('created_at', '>=', $startDate)
                ->groupBy('type')
                ->pluck('count', 'type')
                ->toArray();

            $alertsBySeverity = PerformanceAlert::select('severity', DB::raw('count(*) as count'))
                ->where('created_at', '>=', $startDate)
                ->groupBy('severity')
                ->pluck('count', 'severity')
                ->toArray();

            $averageResolutionTime = PerformanceAlert::whereNotNull('resolved_at')
                ->where('created_at', '>=', $startDate)
                ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) as avg_minutes')
                ->value('avg_minutes');

            return [
                'period' => [
                    'days' => $days,
                    'start_date' => $startDate->toISOString(),
                    'end_date' => now()->toISOString()
                ],
                'total_alerts' => $totalAlerts,
                'alerts_by_type' => $alertsByType,
                'alerts_by_severity' => $alertsBySeverity,
                'average_resolution_time_minutes' => round($averageResolutionTime ?? 0, 2),
                'currently_active' => PerformanceAlert::whereIn('state', [self::STATE_OPEN, self::STATE_ACKNOWLEDGED])->count()
            ];

        } catch (\Exception $e) {
            Log::error('Failed to get alert statistics', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Suppress alerts of a specific type
     */
    public function suppressAlertType(string $type, int $durationMinutes, ?int $userId = null): bool
    {
        try {
            $expiresAt = now()->addMinutes($durationMinutes);

            Cache::put("alert_suppression:{$type}", [
                'suppressed_by' => $userId ?? auth()->id(),
                'suppressed_at' => now()->toISOString(),
                'expires_at' => $expiresAt->toISOString(),
                'duration_minutes' => $durationMinutes
            ], $expiresAt);

            Log::info('Alert type suppressed', [
                'type' => $type,
                'duration_minutes' => $durationMinutes,
                'suppressed_by' => $userId ?? auth()->id()
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to suppress alert type', [
                'type' => $type,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Check if alert type is suppressed
     */
    public function isAlertTypeSuppressed(string $type): bool
    {
        return Cache::has("alert_suppression:{$type}");
    }

    /**
     * Create a new alert record
     */
    protected function createAlert(array $alertData): PerformanceAlert
    {
        $severity = $alertData['severity'] ?? $this->determineSeverity($alertData);
        $message = $this->generateAlertMessage($alertData);

        return PerformanceAlert::create([
            'type' => $alertData['type'],
            'severity' => $severity,
            'severity_weight' => $this->getSeverityWeight($severity),
            'state' => self::STATE_OPEN,
            'message' => $message,
            'data' => $alertData['data'],
            'tenant_id' => $alertData['tenant_id'] ?? tenant('id'),
            'fingerprint' => $this->generateFingerprint($alertData)
        ]);
    }

    /**
     * Find existing alert with same fingerprint
     */
    protected function findExistingAlert(array $alertData): ?PerformanceAlert
    {
        $fingerprint = $this->generateFingerprint($alertData);

        return PerformanceAlert::where('fingerprint', $fingerprint)
            ->where('state', '!=', self::STATE_RESOLVED)
            ->where('created_at', '>=', now()->subHours(1)) // Only recent alerts
            ->first();
    }

    /**
     * Update existing alert (increment count, update timestamp)
     */
    protected function updateExistingAlert(PerformanceAlert $alert, array $alertData): void
    {
        $alert->increment('count');
        $alert->update([
            'updated_at' => now(),
            'data' => array_merge($alert->data ?? [], $alertData['data'])
        ]);

        Log::debug('Existing alert updated', [
            'alert_id' => $alert->id,
            'new_count' => $alert->count
        ]);
    }

    /**
     * Generate unique fingerprint for alert deduplication
     */
    protected function generateFingerprint(array $alertData): string
    {
        $data = [
            'type' => $alertData['type'],
            'tenant_id' => $alertData['tenant_id'] ?? tenant('id'),
            'route' => $alertData['data']['route'] ?? null
        ];

        return md5(json_encode($data));
    }

    /**
     * Generate human-readable alert message
     */
    protected function generateAlertMessage(array $alertData): string
    {
        $type = $alertData['type'];
        $data = $alertData['data'];

        switch ($type) {
            case 'slow_request':
                return sprintf(
                    'Slow response detected on %s: %sms (threshold: %sms)',
                    $data['route'] ?? 'unknown route',
                    $data['response_time'] ?? 'unknown',
                    $data['threshold'] ?? 'unknown'
                );

            case 'high_memory':
                return sprintf(
                    'High memory usage on %s: %sMB',
                    $data['route'] ?? 'unknown route',
                    $data['memory_usage'] ?? 'unknown'
                );

            case 'slow_queries':
                return sprintf(
                    'Slow database queries detected on %s: %d slow queries',
                    $data['route'] ?? 'unknown route',
                    $data['query_count'] ?? 0
                );

            case 'high_error_rate':
                return sprintf(
                    'High error rate detected: %s%% errors',
                    $data['error_rate'] ?? 'unknown'
                );

            case 'database_error':
                return sprintf(
                    'Database error: %s',
                    $data['error'] ?? 'Unknown database error'
                );

            default:
                return sprintf('Performance alert: %s', $type);
        }
    }

    /**
     * Determine alert severity
     */
    protected function determineSeverity(array $alertData): string
    {
        $type = $alertData['type'];
        $data = $alertData['data'];

        switch ($type) {
            case 'slow_request':
                $responseTime = $data['response_time'] ?? 0;
                if ($responseTime > 5000) return self::SEVERITY_CRITICAL;
                if ($responseTime > 2000) return self::SEVERITY_HIGH;
                if ($responseTime > 1000) return self::SEVERITY_MEDIUM;
                return self::SEVERITY_LOW;

            case 'high_memory':
                $memory = $data['memory_usage'] ?? 0;
                if ($memory > 500) return self::SEVERITY_CRITICAL;
                if ($memory > 200) return self::SEVERITY_HIGH;
                if ($memory > 100) return self::SEVERITY_MEDIUM;
                return self::SEVERITY_LOW;

            case 'high_error_rate':
                $errorRate = $data['error_rate'] ?? 0;
                if ($errorRate > 10) return self::SEVERITY_CRITICAL;
                if ($errorRate > 5) return self::SEVERITY_HIGH;
                if ($errorRate > 1) return self::SEVERITY_MEDIUM;
                return self::SEVERITY_LOW;

            case 'database_error':
                return self::SEVERITY_HIGH;

            default:
                return self::SEVERITY_MEDIUM;
        }
    }

    /**
     * Get numeric weight for severity (for sorting)
     */
    protected function getSeverityWeight(string $severity): int
    {
        return match($severity) {
            self::SEVERITY_CRITICAL => 4,
            self::SEVERITY_HIGH => 3,
            self::SEVERITY_MEDIUM => 2,
            self::SEVERITY_LOW => 1,
            default => 0
        };
    }

    /**
     * Send notifications for alert
     */
    protected function sendNotifications(PerformanceAlert $alert): void
    {
        // Skip if alert type is suppressed
        if ($this->isAlertTypeSuppressed($alert->type)) {
            return;
        }

        try {
            // Get notification recipients based on severity
            $recipients = $this->getNotificationRecipients($alert->severity);

            foreach ($recipients as $recipient) {
                Notification::send($recipient, new PerformanceAlertNotification($alert));
            }

            Log::info('Alert notifications sent', [
                'alert_id' => $alert->id,
                'recipients_count' => count($recipients)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to send alert notifications', [
                'alert_id' => $alert->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get notification recipients based on severity
     */
    protected function getNotificationRecipients(string $severity): array
    {
        // This would be configured based on your notification system
        // For now, return empty array as example
        return [];
    }

    /**
     * Schedule alert escalation
     */
    protected function scheduleEscalation(PerformanceAlert $alert): void
    {
        $timeout = self::ESCALATION_TIMEOUTS[$alert->severity] ?? 30;

        // Would schedule a job or use a queue system
        // For now, just log the intent
        Log::debug('Alert escalation scheduled', [
            'alert_id' => $alert->id,
            'timeout_minutes' => $timeout
        ]);
    }

    /**
     * Check if alert should be auto-resolved
     */
    protected function shouldAutoResolve(PerformanceAlert $alert): bool
    {
        // Check if alert conditions have improved
        // This would be specific to each alert type

        switch ($alert->type) {
            case 'slow_request':
                // Check recent response times for the same route
                return $this->checkResponseTimeImproved($alert);

            case 'high_error_rate':
                // Check if error rate has decreased
                return $this->checkErrorRateImproved($alert);

            default:
                // Auto-resolve old alerts (24 hours)
                return $alert->created_at->lt(now()->subHours(24));
        }
    }

    /**
     * Check if response time has improved
     */
    protected function checkResponseTimeImproved(PerformanceAlert $alert): bool
    {
        // Implementation would check recent metrics
        // For now, return false to prevent auto-resolution
        return false;
    }

    /**
     * Check if error rate has improved
     */
    protected function checkErrorRateImproved(PerformanceAlert $alert): bool
    {
        // Implementation would check recent error rates
        // For now, return false to prevent auto-resolution
        return false;
    }

    /**
     * Check if alert type is rate limited
     */
    protected function isRateLimited(string $alertType): bool
    {
        $cacheKey = "alert_rate_limit:{$alertType}";
        $currentCount = Cache::get($cacheKey, 0);

        if ($currentCount >= self::MAX_ALERTS_PER_TYPE) {
            return true;
        }

        Cache::put($cacheKey, $currentCount + 1, now()->addSeconds(self::RATE_LIMIT_WINDOW));
        return false;
    }
}