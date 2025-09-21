<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class ScheduledReport extends Model
{
    use SoftDeletes, LogsActivity;

    protected $connection = 'tenant';

    protected $fillable = [
        'name',
        'description',
        'report_type',
        'schedule_type',
        'schedule_config',
        'format',
        'recipients',
        'filters',
        'is_active',
        'created_by',
        'last_run_at',
        'next_run_at',
        'run_count',
        'last_status',
        'last_error',
    ];

    protected $casts = [
        'schedule_config' => 'array',
        'recipients' => 'array',
        'filters' => 'array',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
        'run_count' => 'integer',
    ];

    protected $attributes = [
        'is_active' => true,
        'run_count' => 0,
        'format' => 'pdf',
        'schedule_type' => 'weekly',
    ];

    /**
     * Get activity log options
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'is_active', 'schedule_type', 'format'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get the user who created this scheduled report
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Check if the report is due to run
     */
    public function isDue(): bool
    {
        return $this->is_active &&
               $this->next_run_at &&
               $this->next_run_at->isPast();
    }

    /**
     * Check if the report is overdue
     */
    public function isOverdue(): bool
    {
        return $this->isDue() &&
               $this->next_run_at->diffInHours(now()) > 1;
    }

    /**
     * Get formatted schedule description
     */
    public function getScheduleDescriptionAttribute(): string
    {
        $config = $this->schedule_config;

        return match ($this->schedule_type) {
            'daily' => 'Daily at ' . ($config['hour'] ?? 6) . ':' . str_pad($config['minute'] ?? 0, 2, '0', STR_PAD_LEFT),
            'weekly' => 'Weekly on ' . $this->getDayName($config['day_of_week'] ?? 1) . ' at ' . ($config['hour'] ?? 6) . ':' . str_pad($config['minute'] ?? 0, 2, '0', STR_PAD_LEFT),
            'monthly' => 'Monthly on day ' . ($config['day_of_month'] ?? 1) . ' at ' . ($config['hour'] ?? 6) . ':' . str_pad($config['minute'] ?? 0, 2, '0', STR_PAD_LEFT),
            'quarterly' => 'Quarterly on first day at ' . ($config['hour'] ?? 6) . ':' . str_pad($config['minute'] ?? 0, 2, '0', STR_PAD_LEFT),
            'yearly' => 'Yearly on January 1st at ' . ($config['hour'] ?? 6) . ':' . str_pad($config['minute'] ?? 0, 2, '0', STR_PAD_LEFT),
            default => 'Unknown schedule',
        };
    }

    /**
     * Get formatted report type
     */
    public function getReportTypeNameAttribute(): string
    {
        $types = [
            'executive_dashboard' => 'Executive Dashboard',
            'daily_operations' => 'Daily Operations',
            'weekly_performance' => 'Weekly Performance',
            'monthly_analytics' => 'Monthly Analytics',
            'customer_insights' => 'Customer Insights',
            'financial_summary' => 'Financial Summary',
        ];

        return $types[$this->report_type] ?? ucwords(str_replace('_', ' ', $this->report_type));
    }

    /**
     * Get status badge color
     */
    public function getStatusColorAttribute(): string
    {
        if (!$this->is_active) return 'secondary';

        return match ($this->last_status) {
            'success' => 'success',
            'failed' => 'danger',
            'running' => 'warning',
            default => 'info',
        };
    }

    /**
     * Get next run in human readable format
     */
    public function getNextRunHumanAttribute(): string
    {
        if (!$this->next_run_at) {
            return 'Not scheduled';
        }

        if ($this->next_run_at->isPast()) {
            return 'Overdue';
        }

        return $this->next_run_at->diffForHumans();
    }

    /**
     * Get last run in human readable format
     */
    public function getLastRunHumanAttribute(): string
    {
        if (!$this->last_run_at) {
            return 'Never';
        }

        return $this->last_run_at->diffForHumans();
    }

    /**
     * Scope for active reports
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for due reports
     */
    public function scopeDue($query)
    {
        return $query->where('is_active', true)
                    ->where('next_run_at', '<=', now());
    }

    /**
     * Scope for overdue reports
     */
    public function scopeOverdue($query)
    {
        return $query->where('is_active', true)
                    ->where('next_run_at', '<', now()->subHour());
    }

    /**
     * Scope by report type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('report_type', $type);
    }

    /**
     * Scope by schedule type
     */
    public function scopeBySchedule($query, string $schedule)
    {
        return $query->where('schedule_type', $schedule);
    }

    /**
     * Helper method to get day name
     */
    protected function getDayName(int $dayOfWeek): string
    {
        $days = [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];

        return $days[$dayOfWeek] ?? 'Unknown';
    }
}