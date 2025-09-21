<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $connection = 'tenant';

    public $timestamps = false; // We only use created_at

    protected $fillable = [
        'user_id',
        'user_type',
        'user_name',
        'user_email',
        'action',
        'description',
        'severity',
        'model_type',
        'model_id',
        'model_identifier',
        'old_values',
        'new_values',
        'changes',
        'metadata',
        'ip_address',
        'user_agent',
        'url',
        'method',
        'route',
        'session_id',
        'request_id',
        'headers',
        'business_process',
        'source',
        'is_sensitive',
        'execution_time_ms',
        'memory_usage_mb',
        'gdpr_relevant',
        'legal_basis',
        'requires_notification',
        'tags',
        'category',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changes' => 'array',
        'metadata' => 'array',
        'headers' => 'array',
        'tags' => 'array',
        'is_sensitive' => 'boolean',
        'gdpr_relevant' => 'boolean',
        'requires_notification' => 'boolean',
        'created_at' => 'datetime',
    ];

    protected $attributes = [
        'severity' => 'medium',
        'user_type' => 'staff',
        'source' => 'web',
        'is_sensitive' => false,
        'gdpr_relevant' => false,
        'requires_notification' => false,
        'category' => 'business',
    ];

    const SEVERITY_LOW = 'low';
    const SEVERITY_MEDIUM = 'medium';
    const SEVERITY_HIGH = 'high';
    const SEVERITY_CRITICAL = 'critical';

    const ACTION_CREATED = 'created';
    const ACTION_UPDATED = 'updated';
    const ACTION_DELETED = 'deleted';
    const ACTION_VIEWED = 'viewed';
    const ACTION_LOGGED_IN = 'logged_in';
    const ACTION_LOGGED_OUT = 'logged_out';
    const ACTION_EXPORTED = 'exported';
    const ACTION_IMPORTED = 'imported';

    const CATEGORY_SECURITY = 'security';
    const CATEGORY_COMPLIANCE = 'compliance';
    const CATEGORY_BUSINESS = 'business';
    const CATEGORY_SYSTEM = 'system';

    const SOURCE_WEB = 'web';
    const SOURCE_API = 'api';
    const SOURCE_MOBILE_APP = 'mobile_app';
    const SOURCE_SYSTEM = 'system';

    /**
     * Get the user who performed the action
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Create an audit log entry
     */
    public static function log(array $data): self
    {
        // Automatically fill some fields from request if available
        if (request()) {
            $data = array_merge([
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'url' => request()->fullUrl(),
                'method' => request()->method(),
                'route' => optional(request()->route())->getName(),
                'session_id' => session()->getId(),
                'request_id' => request()->header('X-Request-ID'),
            ], $data);
        }

        // Add timestamp
        $data['created_at'] = now();

        return static::create($data);
    }

    /**
     * Log user action
     */
    public static function logUserAction(
        int $userId,
        string $action,
        string $description = null,
        array $metadata = []
    ): self {
        $user = User::find($userId);

        return static::log([
            'user_id' => $userId,
            'user_type' => 'staff',
            'user_name' => $user ? $user->full_name : 'Unknown',
            'user_email' => $user ? $user->email : null,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'category' => self::CATEGORY_BUSINESS,
        ]);
    }

    /**
     * Log model changes
     */
    public static function logModelChange(
        Model $model,
        string $action,
        array $oldValues = [],
        array $newValues = [],
        int $userId = null
    ): self {
        $user = $userId ? User::find($userId) : null;

        $changes = [];
        if ($action === self::ACTION_UPDATED) {
            foreach ($newValues as $key => $newValue) {
                $oldValue = $oldValues[$key] ?? null;
                if ($oldValue !== $newValue) {
                    $changes[$key] = [
                        'old' => $oldValue,
                        'new' => $newValue,
                    ];
                }
            }
        }

        return static::log([
            'user_id' => $userId,
            'user_type' => $user ? 'staff' : 'system',
            'user_name' => $user ? $user->full_name : 'System',
            'user_email' => $user?->email,
            'action' => $action,
            'description' => ucfirst($action) . ' ' . class_basename($model),
            'model_type' => get_class($model),
            'model_id' => $model->id,
            'model_identifier' => $model->name ?? $model->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'changes' => $changes,
            'category' => self::CATEGORY_BUSINESS,
            'gdpr_relevant' => static::isGdprRelevant($model, $action),
        ]);
    }

    /**
     * Log security event
     */
    public static function logSecurityEvent(
        string $action,
        string $description,
        string $severity = self::SEVERITY_MEDIUM,
        array $metadata = []
    ): self {
        return static::log([
            'action' => $action,
            'description' => $description,
            'severity' => $severity,
            'category' => self::CATEGORY_SECURITY,
            'is_sensitive' => true,
            'requires_notification' => in_array($severity, [self::SEVERITY_HIGH, self::SEVERITY_CRITICAL]),
            'metadata' => $metadata,
        ]);
    }

    /**
     * Log GDPR-related action
     */
    public static function logGdprAction(
        string $action,
        string $description,
        string $legalBasis = null,
        array $metadata = []
    ): self {
        return static::log([
            'action' => $action,
            'description' => $description,
            'category' => self::CATEGORY_COMPLIANCE,
            'gdpr_relevant' => true,
            'legal_basis' => $legalBasis,
            'is_sensitive' => true,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Check if model action is GDPR relevant
     */
    protected static function isGdprRelevant(Model $model, string $action): bool
    {
        $gdprModels = [Customer::class];
        $gdprActions = [self::ACTION_CREATED, self::ACTION_UPDATED, self::ACTION_DELETED, self::ACTION_VIEWED];

        return in_array(get_class($model), $gdprModels) && in_array($action, $gdprActions);
    }

    /**
     * Get formatted execution time
     */
    public function getFormattedExecutionTimeAttribute(): string
    {
        if (!$this->execution_time_ms) {
            return 'N/A';
        }

        if ($this->execution_time_ms < 1000) {
            return $this->execution_time_ms . 'ms';
        }

        return round($this->execution_time_ms / 1000, 2) . 's';
    }

    /**
     * Get formatted memory usage
     */
    public function getFormattedMemoryUsageAttribute(): string
    {
        if (!$this->memory_usage_mb) {
            return 'N/A';
        }

        return $this->memory_usage_mb . 'MB';
    }

    /**
     * Check if action requires attention
     */
    public function requiresAttention(): bool
    {
        return $this->severity === self::SEVERITY_CRITICAL ||
               $this->requires_notification ||
               $this->category === self::CATEGORY_SECURITY;
    }

    /**
     * Scope for actions by user
     */
    public function scopeByUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for actions by model
     */
    public function scopeByModel($query, string $modelType, int $modelId = null)
    {
        $query = $query->where('model_type', $modelType);

        if ($modelId) {
            $query->where('model_id', $modelId);
        }

        return $query;
    }

    /**
     * Scope for actions by severity
     */
    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Scope for security events
     */
    public function scopeSecurity($query)
    {
        return $query->where('category', self::CATEGORY_SECURITY);
    }

    /**
     * Scope for GDPR-relevant events
     */
    public function scopeGdprRelevant($query)
    {
        return $query->where('gdpr_relevant', true);
    }

    /**
     * Scope for sensitive events
     */
    public function scopeSensitive($query)
    {
        return $query->where('is_sensitive', true);
    }

    /**
     * Scope for events requiring notification
     */
    public function scopeRequiresNotification($query)
    {
        return $query->where('requires_notification', true);
    }

    /**
     * Scope for recent events
     */
    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('created_at', '>=', now()->subHours($hours));
    }

    /**
     * Scope for date range
     */
    public function scopeDateRange($query, $start, $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }

    /**
     * Scope by action
     */
    public function scopeByAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    /**
     * Scope by category
     */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope by source
     */
    public function scopeBySource($query, string $source)
    {
        return $query->where('source', $source);
    }

    /**
     * Scope for high priority events
     */
    public function scopeHighPriority($query)
    {
        return $query->whereIn('severity', [self::SEVERITY_HIGH, self::SEVERITY_CRITICAL])
                    ->orWhere('requires_notification', true);
    }
}