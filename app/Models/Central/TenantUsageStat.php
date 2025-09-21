<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantUsageStat extends Model
{
    protected $connection = 'mysql'; // Central database

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_id',
        'date',
        'metric',
        'value',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'date' => 'date',
        'metadata' => 'array',
        'value' => 'integer',
    ];

    /**
     * Get the tenant that owns the usage stat.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Scope to get usage for a specific metric.
     */
    public function scopeForMetric($query, string $metric)
    {
        return $query->where('metric', $metric);
    }

    /**
     * Scope to get usage for a date range.
     */
    public function scopeDateRange($query, $start, $end)
    {
        return $query->whereBetween('date', [$start, $end]);
    }

    /**
     * Scope to get usage for current month.
     */
    public function scopeCurrentMonth($query)
    {
        return $query->whereMonth('date', now()->month)
                    ->whereYear('date', now()->year);
    }

    /**
     * Scope to get usage for previous month.
     */
    public function scopePreviousMonth($query)
    {
        $previousMonth = now()->subMonth();
        return $query->whereMonth('date', $previousMonth->month)
                    ->whereYear('date', $previousMonth->year);
    }

    /**
     * Get aggregated usage for a metric over a period.
     */
    public static function getAggregatedUsage(int $tenantId, string $metric, $start, $end, string $aggregation = 'sum')
    {
        $query = static::where('tenant_id', $tenantId)
                      ->where('metric', $metric)
                      ->whereBetween('date', [$start, $end]);

        return match($aggregation) {
            'sum' => $query->sum('value'),
            'avg' => $query->avg('value'),
            'max' => $query->max('value'),
            'min' => $query->min('value'),
            'count' => $query->count(),
            default => $query->sum('value'),
        };
    }

    /**
     * Get top tenants by usage for a metric.
     */
    public static function getTopTenants(string $metric, $start, $end, int $limit = 10)
    {
        return static::select('tenant_id')
                    ->selectRaw('SUM(value) as total_usage')
                    ->where('metric', $metric)
                    ->whereBetween('date', [$start, $end])
                    ->groupBy('tenant_id')
                    ->orderByDesc('total_usage')
                    ->limit($limit)
                    ->with('tenant')
                    ->get();
    }
}