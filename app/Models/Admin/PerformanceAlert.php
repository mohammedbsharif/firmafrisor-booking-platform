<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

/**
 * Performance Alert Model
 *
 * @property int $id
 * @property string $type
 * @property string $severity
 * @property int $severity_weight
 * @property string $state
 * @property string $message
 * @property array|null $data
 * @property string|null $tenant_id
 * @property string $fingerprint
 * @property int $count
 * @property \Carbon\Carbon|null $acknowledged_at
 * @property int|null $acknowledged_by
 * @property \Carbon\Carbon|null $resolved_at
 * @property int|null $resolved_by
 * @property string|null $resolution
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class PerformanceAlert extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'severity',
        'severity_weight',
        'state',
        'message',
        'data',
        'tenant_id',
        'fingerprint',
        'count',
        'acknowledged_at',
        'acknowledged_by',
        'resolved_at',
        'resolved_by',
        'resolution'
    ];

    protected $casts = [
        'data' => 'array',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
        'count' => 'integer',
        'severity_weight' => 'integer'
    ];

    // Alert severity constants
    const SEVERITY_LOW = 'low';
    const SEVERITY_MEDIUM = 'medium';
    const SEVERITY_HIGH = 'high';
    const SEVERITY_CRITICAL = 'critical';

    // Alert state constants
    const STATE_OPEN = 'open';
    const STATE_ACKNOWLEDGED = 'acknowledged';
    const STATE_RESOLVED = 'resolved';
    const STATE_SUPPRESSED = 'suppressed';

    /**
     * Get the user who acknowledged the alert
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /**
     * Get the user who resolved the alert
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Scope for active alerts
     */
    public function scopeActive($query)
    {
        return $query->whereIn('state', [self::STATE_OPEN, self::STATE_ACKNOWLEDGED]);
    }

    /**
     * Scope for open alerts
     */
    public function scopeOpen($query)
    {
        return $query->where('state', self::STATE_OPEN);
    }

    /**
     * Scope for acknowledged alerts
     */
    public function scopeAcknowledged($query)
    {
        return $query->where('state', self::STATE_ACKNOWLEDGED);
    }

    /**
     * Scope for resolved alerts
     */
    public function scopeResolved($query)
    {
        return $query->where('state', self::STATE_RESOLVED);
    }

    /**
     * Scope for alerts of specific severity
     */
    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Scope for high priority alerts
     */
    public function scopeHighPriority($query)
    {
        return $query->whereIn('severity', [self::SEVERITY_HIGH, self::SEVERITY_CRITICAL]);
    }

    /**
     * Scope for alerts of specific type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for tenant-specific alerts
     */
    public function scopeForTenant($query, string $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Scope for recent alerts
     */
    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('created_at', '>=', now()->subHours($hours));
    }

    /**
     * Get the age of the alert in minutes
     */
    public function getAgeInMinutesAttribute(): int
    {
        return $this->created_at->diffInMinutes(now());
    }

    /**
     * Get the duration the alert was open (in minutes)
     */
    public function getOpenDurationAttribute(): ?int
    {
        if (!$this->resolved_at) {
            return null;
        }

        return $this->created_at->diffInMinutes($this->resolved_at);
    }

    /**
     * Check if alert is overdue for acknowledgment
     */
    public function isOverdueForAcknowledgment(): bool
    {
        if ($this->state !== self::STATE_OPEN) {
            return false;
        }

        $thresholds = [
            self::SEVERITY_CRITICAL => 5,  // minutes
            self::SEVERITY_HIGH => 15,
            self::SEVERITY_MEDIUM => 30,
            self::SEVERITY_LOW => 60
        ];

        $threshold = $thresholds[$this->severity] ?? 30;

        return $this->getAgeInMinutesAttribute() > $threshold;
    }

    /**
     * Check if alert is escalated
     */
    public function isEscalated(): bool
    {
        return $this->isOverdueForAcknowledgment() && $this->state === self::STATE_OPEN;
    }

    /**
     * Get severity color for UI display
     */
    public function getSeverityColorAttribute(): string
    {
        return match($this->severity) {
            self::SEVERITY_CRITICAL => 'red',
            self::SEVERITY_HIGH => 'orange',
            self::SEVERITY_MEDIUM => 'yellow',
            self::SEVERITY_LOW => 'blue',
            default => 'gray'
        };
    }

    /**
     * Get state color for UI display
     */
    public function getStateColorAttribute(): string
    {
        return match($this->state) {
            self::STATE_OPEN => 'red',
            self::STATE_ACKNOWLEDGED => 'yellow',
            self::STATE_RESOLVED => 'green',
            self::STATE_SUPPRESSED => 'gray',
            default => 'gray'
        };
    }

    /**
     * Get human-readable severity
     */
    public function getSeverityLabelAttribute(): string
    {
        return ucfirst($this->severity);
    }

    /**
     * Get human-readable state
     */
    public function getStateLabelAttribute(): string
    {
        return match($this->state) {
            self::STATE_OPEN => 'Open',
            self::STATE_ACKNOWLEDGED => 'Acknowledged',
            self::STATE_RESOLVED => 'Resolved',
            self::STATE_SUPPRESSED => 'Suppressed',
            default => ucfirst($this->state)
        };
    }

    /**
     * Get formatted alert data for display
     */
    public function getFormattedDataAttribute(): array
    {
        if (!$this->data) {
            return [];
        }

        $formatted = [];

        foreach ($this->data as $key => $value) {
            $label = str_replace('_', ' ', ucfirst($key));

            if (is_numeric($value)) {
                if (str_contains($key, 'time') || str_contains($key, 'duration')) {
                    $formatted[$label] = number_format($value, 2) . 'ms';
                } elseif (str_contains($key, 'memory')) {
                    $formatted[$label] = number_format($value, 2) . 'MB';
                } elseif (str_contains($key, 'rate') || str_contains($key, 'percent')) {
                    $formatted[$label] = number_format($value, 2) . '%';
                } else {
                    $formatted[$label] = is_float($value) ? number_format($value, 2) : $value;
                }
            } elseif (is_array($value)) {
                $formatted[$label] = implode(', ', array_slice($value, 0, 3));
                if (count($value) > 3) {
                    $formatted[$label] .= '...';
                }
            } else {
                $formatted[$label] = (string) $value;
            }
        }

        return $formatted;
    }

    /**
     * Mark alert as acknowledged
     */
    public function acknowledge(?int $userId = null): bool
    {
        if ($this->state === self::STATE_RESOLVED) {
            return false;
        }

        return $this->update([
            'state' => self::STATE_ACKNOWLEDGED,
            'acknowledged_at' => now(),
            'acknowledged_by' => $userId ?? auth()->id()
        ]);
    }

    /**
     * Mark alert as resolved
     */
    public function resolve(?int $userId = null, ?string $resolution = null): bool
    {
        return $this->update([
            'state' => self::STATE_RESOLVED,
            'resolved_at' => now(),
            'resolved_by' => $userId ?? auth()->id(),
            'resolution' => $resolution
        ]);
    }

    /**
     * Increment alert count
     */
    public function incrementCount(): bool
    {
        return $this->increment('count') && $this->touch();
    }

    /**
     * Get similar alerts (same fingerprint)
     */
    public function getSimilarAlerts()
    {
        return static::where('fingerprint', $this->fingerprint)
            ->where('id', '!=', $this->id)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Boot method to set severity weight
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($alert) {
            if (!$alert->severity_weight) {
                $alert->severity_weight = match($alert->severity) {
                    self::SEVERITY_CRITICAL => 4,
                    self::SEVERITY_HIGH => 3,
                    self::SEVERITY_MEDIUM => 2,
                    self::SEVERITY_LOW => 1,
                    default => 0
                };
            }
        });
    }
}