<?php

namespace App\Services\Audit;

use App\Models\Tenant\AuditLog;
use App\Models\Tenant\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AuditLogger
{
    protected SecurityEventService $securityService;
    protected ActivityTracker $activityTracker;
    protected ThreatDetector $threatDetector;
    protected LogRetentionService $retentionService;

    // Event categories
    const CATEGORY_AUTHENTICATION = 'authentication';
    const CATEGORY_AUTHORIZATION = 'authorization';
    const CATEGORY_DATA_ACCESS = 'data_access';
    const CATEGORY_ADMINISTRATION = 'administration';
    const CATEGORY_BOOKING = 'booking';
    const CATEGORY_SYSTEM = 'system';
    const CATEGORY_COMPLIANCE = 'compliance';
    const CATEGORY_SECURITY = 'security';

    // Security levels
    const LEVEL_INFO = 'info';
    const LEVEL_LOW = 'low';
    const LEVEL_MEDIUM = 'medium';
    const LEVEL_HIGH = 'high';
    const LEVEL_CRITICAL = 'critical';

    // Event types
    const TYPE_LOGIN = 'login';
    const TYPE_LOGOUT = 'logout';
    const TYPE_ACCESS_DENIED = 'access_denied';
    const TYPE_DATA_EXPORT = 'data_export';
    const TYPE_PRIVILEGE_ESCALATION = 'privilege_escalation';
    const TYPE_CONFIGURATION_CHANGE = 'configuration_change';
    const TYPE_BOOKING_CREATED = 'booking_created';
    const TYPE_BOOKING_MODIFIED = 'booking_modified';
    const TYPE_BOOKING_CANCELLED = 'booking_cancelled';
    const TYPE_CUSTOMER_DATA_ACCESS = 'customer_data_access';
    const TYPE_SECURITY_VIOLATION = 'security_violation';
    const TYPE_POLICY_VIOLATION = 'policy_violation';
    const TYPE_SYSTEM_ERROR = 'system_error';

    public function __construct(
        SecurityEventService $securityService,
        ActivityTracker $activityTracker,
        ThreatDetector $threatDetector,
        LogRetentionService $retentionService
    ) {
        $this->securityService = $securityService;
        $this->activityTracker = $activityTracker;
        $this->threatDetector = $threatDetector;
        $this->retentionService = $retentionService;
    }

    /**
     * Log a comprehensive audit event
     */
    public function log(array $data): AuditLog
    {
        $enrichedData = $this->enrichEventData($data);

        // Check for threats and security patterns
        $threatAnalysis = $this->threatDetector->analyze($enrichedData);
        if ($threatAnalysis['is_threat']) {
            $enrichedData['is_threat'] = true;
            $enrichedData['threat_score'] = $threatAnalysis['score'];
            $enrichedData['threat_indicators'] = $threatAnalysis['indicators'];
            $enrichedData['severity'] = $this->escalateSeverity($enrichedData['severity'], $threatAnalysis['score']);
        }

        // Create audit log entry
        $auditLog = $this->createAuditEntry($enrichedData);

        // Track user activity
        if (isset($enrichedData['user_id'])) {
            $this->activityTracker->track($enrichedData['user_id'], $enrichedData);
        }

        // Handle high-priority events
        if ($this->isHighPriority($auditLog)) {
            $this->handleHighPriorityEvent($auditLog);
        }

        // Queue async processing for performance
        if ($this->shouldProcessAsync($enrichedData)) {
            Queue::push(new \App\Jobs\ProcessAuditEvent($auditLog->id));
        }

        return $auditLog;
    }

    /**
     * Log authentication events
     */
    public function logAuthentication(string $eventType, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_AUTHENTICATION,
            'action' => $eventType,
            'severity' => $this->getAuthenticationSeverity($eventType),
            'gdpr_relevant' => true,
            'is_sensitive' => true,
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log authorization failures
     */
    public function logAuthorizationFailure(string $resource, string $action, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_AUTHORIZATION,
            'action' => self::TYPE_ACCESS_DENIED,
            'description' => "Access denied to {$resource} for action {$action}",
            'severity' => self::LEVEL_MEDIUM,
            'metadata' => [
                'resource' => $resource,
                'attempted_action' => $action,
            ],
            'is_sensitive' => true,
            'requires_notification' => true,
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log data access events (GDPR compliance)
     */
    public function logDataAccess(string $dataType, string $purpose, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_DATA_ACCESS,
            'action' => self::TYPE_CUSTOMER_DATA_ACCESS,
            'description' => "Accessed {$dataType} data for {$purpose}",
            'severity' => self::LEVEL_MEDIUM,
            'gdpr_relevant' => true,
            'legal_basis' => $data['legal_basis'] ?? 'legitimate_interest',
            'metadata' => [
                'data_type' => $dataType,
                'purpose' => $purpose,
                'data_fields' => $data['fields'] ?? [],
            ],
            'is_sensitive' => true,
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log administrative actions
     */
    public function logAdministrativeAction(string $action, string $description, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_ADMINISTRATION,
            'action' => $action,
            'description' => $description,
            'severity' => self::LEVEL_HIGH,
            'requires_notification' => true,
            'is_sensitive' => true,
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log booking lifecycle events
     */
    public function logBookingEvent(string $eventType, Model $booking, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_BOOKING,
            'action' => $eventType,
            'model_type' => get_class($booking),
            'model_id' => $booking->id,
            'model_identifier' => "Booking #{$booking->id}",
            'severity' => self::LEVEL_LOW,
            'business_process' => 'booking_management',
            'gdpr_relevant' => true,
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log security violations
     */
    public function logSecurityViolation(string $violation, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_SECURITY,
            'action' => self::TYPE_SECURITY_VIOLATION,
            'description' => $violation,
            'severity' => self::LEVEL_HIGH,
            'is_sensitive' => true,
            'requires_notification' => true,
            'metadata' => [
                'violation_type' => $violation,
                'detected_at' => now()->toISOString(),
            ],
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log system events
     */
    public function logSystemEvent(string $eventType, string $description, array $data = []): AuditLog
    {
        $baseData = [
            'category' => self::CATEGORY_SYSTEM,
            'action' => $eventType,
            'description' => $description,
            'severity' => self::LEVEL_INFO,
            'user_type' => 'system',
            'user_name' => 'System',
        ];

        return $this->log(array_merge($baseData, $data));
    }

    /**
     * Log model changes with diff tracking
     */
    public function logModelChange(Model $model, string $action, array $oldValues = [], array $newValues = [], ?int $userId = null): AuditLog
    {
        $changes = $this->calculateChanges($oldValues, $newValues);
        $isGdprRelevant = $this->isGdprRelevantModel($model);
        $isSensitive = $this->containsSensitiveData($model, $changes);

        $data = [
            'category' => self::CATEGORY_DATA_ACCESS,
            'action' => $action,
            'description' => ucfirst($action) . ' ' . class_basename($model),
            'model_type' => get_class($model),
            'model_id' => $model->id,
            'model_identifier' => $this->getModelIdentifier($model),
            'old_values' => $this->sanitizeData($oldValues, $isSensitive),
            'new_values' => $this->sanitizeData($newValues, $isSensitive),
            'changes' => $this->sanitizeData($changes, $isSensitive),
            'severity' => $this->getModelChangeSeverity($model, $action, $changes),
            'gdpr_relevant' => $isGdprRelevant,
            'is_sensitive' => $isSensitive,
            'user_id' => $userId,
        ];

        return $this->log($data);
    }

    /**
     * Enrich event data with context
     */
    protected function enrichEventData(array $data): array
    {
        $request = request();

        $enriched = array_merge([
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'url' => $request?->fullUrl(),
            'method' => $request?->method(),
            'route' => optional($request?->route())->getName(),
            'session_id' => session()?->getId(),
            'request_id' => $request?->header('X-Request-ID') ?? Str::uuid(),
            'headers' => $this->getImportantHeaders($request),
            'source' => $this->detectSource($request),
            'created_at' => now(),
            'execution_time_ms' => $this->getExecutionTime(),
            'memory_usage_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
        ], $data);

        // Add user context if available
        if (auth()->check()) {
            $user = auth()->user();
            $enriched = array_merge($enriched, [
                'user_id' => $user->id,
                'user_type' => $user->role ?? 'staff',
                'user_name' => $user->full_name ?? $user->name,
                'user_email' => $user->email,
            ]);
        }

        return $enriched;
    }

    /**
     * Create audit log entry with optimized batch processing
     */
    protected function createAuditEntry(array $data): AuditLog
    {
        // Use batch processing for high-volume scenarios
        if ($this->shouldBatchProcess()) {
            return $this->addToBatch($data);
        }

        return AuditLog::create($data);
    }

    /**
     * Calculate field-level changes
     */
    protected function calculateChanges(array $oldValues, array $newValues): array
    {
        $changes = [];

        // Check for new and changed values
        foreach ($newValues as $key => $newValue) {
            $oldValue = $oldValues[$key] ?? null;
            if ($oldValue !== $newValue) {
                $changes[$key] = [
                    'old' => $oldValue,
                    'new' => $newValue,
                ];
            }
        }

        // Check for deleted values
        foreach ($oldValues as $key => $oldValue) {
            if (!array_key_exists($key, $newValues)) {
                $changes[$key] = [
                    'old' => $oldValue,
                    'new' => null,
                ];
            }
        }

        return $changes;
    }

    /**
     * Sanitize sensitive data based on context
     */
    protected function sanitizeData(array $data, bool $isSensitive): array
    {
        if (!$isSensitive) {
            return $data;
        }

        $sensitiveFields = [
            'password', 'password_confirmation', 'token', 'secret',
            'credit_card', 'ssn', 'social_security', 'bank_account',
            'two_factor_secret', 'backup_codes'
        ];

        foreach ($data as $key => $value) {
            if (is_string($key) && Str::contains(strtolower($key), $sensitiveFields)) {
                $data[$key] = '[REDACTED]';
            }
        }

        return $data;
    }

    /**
     * Determine if model is GDPR relevant
     */
    protected function isGdprRelevantModel(Model $model): bool
    {
        $gdprModels = [
            \App\Models\Tenant\Customer::class,
            \App\Models\Tenant\User::class,
            \App\Models\Tenant\Booking::class,
        ];

        return in_array(get_class($model), $gdprModels);
    }

    /**
     * Check if data contains sensitive information
     */
    protected function containsSensitiveData(Model $model, array $changes): bool
    {
        $sensitiveModels = [
            \App\Models\Tenant\Customer::class,
            \App\Models\Tenant\User::class,
        ];

        if (!in_array(get_class($model), $sensitiveModels)) {
            return false;
        }

        $sensitiveFields = ['email', 'phone', 'address', 'personal_notes'];

        foreach ($changes as $field => $change) {
            if (in_array($field, $sensitiveFields)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get model identifier for logging
     */
    protected function getModelIdentifier(Model $model): string
    {
        if (isset($model->name)) {
            return $model->name;
        }

        if (isset($model->full_name)) {
            return $model->full_name;
        }

        if (isset($model->email)) {
            return $model->email;
        }

        return class_basename($model) . " #{$model->id}";
    }

    /**
     * Determine severity for authentication events
     */
    protected function getAuthenticationSeverity(string $eventType): string
    {
        return match($eventType) {
            self::TYPE_LOGIN => self::LEVEL_LOW,
            self::TYPE_LOGOUT => self::LEVEL_LOW,
            'login_failed' => self::LEVEL_MEDIUM,
            'account_locked' => self::LEVEL_HIGH,
            'suspicious_login' => self::LEVEL_HIGH,
            'brute_force_attempt' => self::LEVEL_CRITICAL,
            default => self::LEVEL_MEDIUM,
        };
    }

    /**
     * Determine severity for model changes
     */
    protected function getModelChangeSeverity(Model $model, string $action, array $changes): string
    {
        // Critical: Sensitive data deletion
        if ($action === 'deleted' && $this->isGdprRelevantModel($model)) {
            return self::LEVEL_HIGH;
        }

        // High: Admin privilege changes
        if ($model instanceof User && isset($changes['role'])) {
            return self::LEVEL_HIGH;
        }

        // Medium: Sensitive data modifications
        if ($this->containsSensitiveData($model, $changes)) {
            return self::LEVEL_MEDIUM;
        }

        return self::LEVEL_LOW;
    }

    /**
     * Check if event is high priority
     */
    protected function isHighPriority(AuditLog $log): bool
    {
        return $log->severity === self::LEVEL_CRITICAL ||
               $log->severity === self::LEVEL_HIGH ||
               $log->requires_notification ||
               $log->category === self::CATEGORY_SECURITY;
    }

    /**
     * Handle high priority events
     */
    protected function handleHighPriorityEvent(AuditLog $log): void
    {
        // Send real-time notifications
        if ($log->requires_notification) {
            $this->securityService->sendSecurityAlert($log);
        }

        // Check for automated responses
        if ($log->severity === self::LEVEL_CRITICAL) {
            $this->threatDetector->triggerAutomatedResponse($log);
        }
    }

    /**
     * Escalate severity based on threat score
     */
    protected function escalateSeverity(string $currentSeverity, float $threatScore): string
    {
        if ($threatScore >= 0.8) return self::LEVEL_CRITICAL;
        if ($threatScore >= 0.6) return self::LEVEL_HIGH;
        if ($threatScore >= 0.4) return self::LEVEL_MEDIUM;

        return $currentSeverity;
    }

    /**
     * Detect request source
     */
    protected function detectSource(?Request $request): string
    {
        if (!$request) return 'system';

        if ($request->is('api/*')) return 'api';
        if ($request->header('X-Mobile-App')) return 'mobile_app';

        return 'web';
    }

    /**
     * Get important headers for audit trail
     */
    protected function getImportantHeaders(?Request $request): array
    {
        if (!$request) return [];

        $importantHeaders = [
            'X-Forwarded-For', 'X-Real-IP', 'X-Request-ID',
            'X-Mobile-App', 'X-API-Version', 'Authorization'
        ];

        $headers = [];
        foreach ($importantHeaders as $header) {
            if ($value = $request->header($header)) {
                $headers[$header] = $header === 'Authorization' ? '[REDACTED]' : $value;
            }
        }

        return $headers;
    }

    /**
     * Get execution time for performance monitoring
     */
    protected function getExecutionTime(): ?int
    {
        if (defined('LARAVEL_START')) {
            return round((microtime(true) - LARAVEL_START) * 1000);
        }

        return null;
    }

    /**
     * Determine if should process asynchronously
     */
    protected function shouldProcessAsync(array $data): bool
    {
        // Process async for non-critical events to maintain performance
        return !in_array($data['severity'] ?? '', [self::LEVEL_HIGH, self::LEVEL_CRITICAL]);
    }

    /**
     * Determine if should use batch processing
     */
    protected function shouldBatchProcess(): bool
    {
        // Use batch processing during high-volume periods
        $currentLoad = Cache::get('audit_log_rate', 0);
        return $currentLoad > 100; // More than 100 events per minute
    }

    /**
     * Add to batch processing queue
     */
    protected function addToBatch(array $data): AuditLog
    {
        $batchKey = 'audit_batch_' . now()->format('Y-m-d-H-i');
        $batch = Cache::get($batchKey, []);
        $batch[] = $data;

        Cache::put($batchKey, $batch, 300); // 5 minutes

        // If batch is large enough, process it
        if (count($batch) >= 50) {
            Queue::push(new \App\Jobs\ProcessAuditBatch($batchKey));
        }

        // Return a placeholder audit log for immediate response
        return new AuditLog($data);
    }

    /**
     * Get audit statistics for monitoring
     */
    public function getStatistics(int $hours = 24): array
    {
        $since = now()->subHours($hours);

        return [
            'total_events' => AuditLog::where('created_at', '>=', $since)->count(),
            'by_severity' => AuditLog::where('created_at', '>=', $since)
                ->selectRaw('severity, count(*) as count')
                ->groupBy('severity')
                ->pluck('count', 'severity')
                ->toArray(),
            'by_category' => AuditLog::where('created_at', '>=', $since)
                ->selectRaw('category, count(*) as count')
                ->groupBy('category')
                ->pluck('count', 'category')
                ->toArray(),
            'security_events' => AuditLog::where('created_at', '>=', $since)
                ->where('category', self::CATEGORY_SECURITY)
                ->count(),
            'gdpr_events' => AuditLog::where('created_at', '>=', $since)
                ->where('gdpr_relevant', true)
                ->count(),
            'unique_users' => AuditLog::where('created_at', '>=', $since)
                ->whereNotNull('user_id')
                ->distinct('user_id')
                ->count(),
            'unique_ips' => AuditLog::where('created_at', '>=', $since)
                ->whereNotNull('ip_address')
                ->distinct('ip_address')
                ->count(),
        ];
    }

    /**
     * Search audit logs with advanced filtering
     */
    public function search(array $filters = [], int $limit = 100): \Illuminate\Pagination\LengthAwarePaginator
    {
        $query = AuditLog::query();

        // Apply filters
        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (!empty($filters['severity'])) {
            $query->whereIn('severity', (array) $filters['severity']);
        }

        if (!empty($filters['action'])) {
            $query->where('action', 'like', '%' . $filters['action'] . '%');
        }

        if (!empty($filters['model_type'])) {
            $query->where('model_type', $filters['model_type']);
        }

        if (!empty($filters['ip_address'])) {
            $query->where('ip_address', $filters['ip_address']);
        }

        if (!empty($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('user_name', 'like', "%{$search}%")
                  ->orWhere('user_email', 'like', "%{$search}%")
                  ->orWhere('model_identifier', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('created_at', 'desc')
                    ->paginate($limit);
    }
}