<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class StoreUserActivity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected array $activityData;

    public function __construct(array $activityData)
    {
        $this->activityData = $activityData;
    }

    /**
     * Execute the job
     */
    public function handle(): void
    {
        try {
            $this->storeActivityInDatabase();
            $this->updateUserStatistics();
            $this->performAnalytics();

        } catch (\Exception $e) {
            Log::error("Failed to store user activity", [
                'activity_data' => $this->activityData,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Store activity in persistent database
     */
    protected function storeActivityInDatabase(): void
    {
        DB::table('user_activities')->insert([
            'user_id' => $this->activityData['user_id'],
            'activity_type' => $this->activityData['activity']['activity_type'] ?? 'unknown',
            'category' => $this->activityData['activity']['category'] ?? null,
            'action' => $this->activityData['activity']['action'] ?? null,
            'ip_address' => $this->activityData['activity']['ip_address'] ?? null,
            'user_agent' => $this->activityData['activity']['user_agent'] ?? null,
            'url' => $this->activityData['activity']['url'] ?? null,
            'device_fingerprint' => $this->activityData['activity']['device_fingerprint'] ?? null,
            'session_id' => $this->activityData['activity']['session_id'] ?? null,
            'execution_time_ms' => $this->activityData['activity']['execution_time_ms'] ?? null,
            'severity' => $this->activityData['activity']['severity'] ?? 'low',
            'metadata' => json_encode($this->activityData['activity']['metadata'] ?? []),
            'analysis' => json_encode($this->activityData['analysis'] ?? []),
            'created_at' => Carbon::parse($this->activityData['activity']['timestamp']),
            'updated_at' => now(),
        ]);
    }

    /**
     * Update user activity statistics
     */
    protected function updateUserStatistics(): void
    {
        $userId = $this->activityData['user_id'];

        // Update daily activity count
        $today = now()->format('Y-m-d');
        DB::table('user_activity_stats')
            ->updateOrInsert(
                ['user_id' => $userId, 'date' => $today],
                [
                    'activity_count' => DB::raw('activity_count + 1'),
                    'last_activity_at' => now(),
                    'updated_at' => now(),
                ]
            );

        // Update weekly aggregates
        $this->updateWeeklyStats($userId);

        // Update monthly aggregates
        $this->updateMonthlyStats($userId);
    }

    /**
     * Update weekly statistics
     */
    protected function updateWeeklyStats(int $userId): void
    {
        $weekStart = now()->startOfWeek()->format('Y-m-d');

        DB::table('user_weekly_stats')
            ->updateOrInsert(
                ['user_id' => $userId, 'week_start' => $weekStart],
                [
                    'activity_count' => DB::raw('activity_count + 1'),
                    'unique_ips' => DB::raw('(SELECT COUNT(DISTINCT ip_address) FROM user_activities WHERE user_id = ? AND created_at >= ?)', [$userId, $weekStart]),
                    'avg_session_duration' => $this->calculateAverageSessionDuration($userId, $weekStart),
                    'updated_at' => now(),
                ]
            );
    }

    /**
     * Update monthly statistics
     */
    protected function updateMonthlyStats(int $userId): void
    {
        $monthStart = now()->startOfMonth()->format('Y-m-d');

        DB::table('user_monthly_stats')
            ->updateOrInsert(
                ['user_id' => $userId, 'month_start' => $monthStart],
                [
                    'activity_count' => DB::raw('activity_count + 1'),
                    'unique_ips' => DB::raw('(SELECT COUNT(DISTINCT ip_address) FROM user_activities WHERE user_id = ? AND created_at >= ?)', [$userId, $monthStart]),
                    'data_access_count' => DB::raw('(SELECT COUNT(*) FROM user_activities WHERE user_id = ? AND category = "data_access" AND created_at >= ?)', [$userId, $monthStart]),
                    'admin_actions' => DB::raw('(SELECT COUNT(*) FROM user_activities WHERE user_id = ? AND category = "administration" AND created_at >= ?)', [$userId, $monthStart]),
                    'updated_at' => now(),
                ]
            );
    }

    /**
     * Perform analytics and pattern detection
     */
    protected function performAnalytics(): void
    {
        $analysis = $this->activityData['analysis'] ?? [];

        if (isset($analysis['is_anomalous']) && $analysis['is_anomalous']) {
            $this->handleAnomalousActivity();
        }

        $this->updateBehavioralBaseline();
        $this->checkForTrends();
    }

    /**
     * Handle anomalous activity
     */
    protected function handleAnomalousActivity(): void
    {
        $userId = $this->activityData['user_id'];
        $analysis = $this->activityData['analysis'];

        // Store anomaly record
        DB::table('activity_anomalies')->insert([
            'user_id' => $userId,
            'anomaly_type' => $analysis['pattern'] ?? 'unknown',
            'anomaly_score' => $analysis['anomaly_score'] ?? 0.0,
            'indicators' => json_encode($analysis['indicators'] ?? []),
            'activity_data' => json_encode($this->activityData['activity']),
            'detected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Update user risk profile
        $this->updateUserRiskProfile($userId, $analysis['anomaly_score']);

        Log::channel('security')->info("Anomalous activity stored", [
            'user_id' => $userId,
            'anomaly_score' => $analysis['anomaly_score'],
            'pattern' => $analysis['pattern'],
        ]);
    }

    /**
     * Update behavioral baseline for user
     */
    protected function updateBehavioralBaseline(): void
    {
        $userId = $this->activityData['user_id'];
        $activity = $this->activityData['activity'];

        // Update typical activity patterns
        $baseline = [
            'typical_hours' => $this->calculateTypicalHours($userId),
            'common_ips' => $this->getCommonIps($userId),
            'average_session_duration' => $this->calculateAverageSessionDuration($userId),
            'typical_actions' => $this->getTypicalActions($userId),
            'device_patterns' => $this->getDevicePatterns($userId),
        ];

        // Store or update baseline
        DB::table('user_behavioral_baselines')
            ->updateOrInsert(
                ['user_id' => $userId],
                [
                    'baseline_data' => json_encode($baseline),
                    'last_calculated' => now(),
                    'updated_at' => now(),
                ]
            );
    }

    /**
     * Check for activity trends
     */
    protected function checkForTrends(): void
    {
        $userId = $this->activityData['user_id'];

        // Check for increasing activity trends
        $recentActivity = $this->getRecentActivityTrend($userId);

        if ($recentActivity['is_trending']) {
            DB::table('activity_trends')->insert([
                'user_id' => $userId,
                'trend_type' => $recentActivity['trend_type'],
                'trend_value' => $recentActivity['trend_value'],
                'period_start' => $recentActivity['period_start'],
                'period_end' => $recentActivity['period_end'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Update user risk profile
     */
    protected function updateUserRiskProfile(int $userId, float $anomalyScore): void
    {
        // Get current risk score
        $currentRisk = DB::table('user_risk_profiles')
            ->where('user_id', $userId)
            ->value('risk_score') ?? 0.0;

        // Calculate new risk score (weighted average)
        $newRiskScore = ($currentRisk * 0.7) + ($anomalyScore * 0.3);

        DB::table('user_risk_profiles')
            ->updateOrInsert(
                ['user_id' => $userId],
                [
                    'risk_score' => $newRiskScore,
                    'last_anomaly_at' => now(),
                    'anomaly_count' => DB::raw('anomaly_count + 1'),
                    'updated_at' => now(),
                ]
            );
    }

    /**
     * Calculate typical active hours for user
     */
    protected function calculateTypicalHours(int $userId): array
    {
        $activities = DB::table('user_activities')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays(30))
            ->select(DB::raw('HOUR(created_at) as hour, COUNT(*) as count'))
            ->groupBy('hour')
            ->orderBy('count', 'desc')
            ->limit(8) // Top 8 hours
            ->pluck('hour')
            ->toArray();

        return $activities;
    }

    /**
     * Get common IP addresses for user
     */
    protected function getCommonIps(int $userId): array
    {
        return DB::table('user_activities')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('ip_address')
            ->select('ip_address', DB::raw('COUNT(*) as count'))
            ->groupBy('ip_address')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->pluck('ip_address')
            ->toArray();
    }

    /**
     * Calculate average session duration
     */
    protected function calculateAverageSessionDuration(int $userId, ?string $since = null): float
    {
        $query = DB::table('user_activities')
            ->where('user_id', $userId);

        if ($since) {
            $query->where('created_at', '>=', $since);
        } else {
            $query->where('created_at', '>=', now()->subDays(7));
        }

        // Simplified calculation - in reality, you'd calculate actual session durations
        return $query->avg('execution_time_ms') ?? 0.0;
    }

    /**
     * Get typical actions for user
     */
    protected function getTypicalActions(int $userId): array
    {
        return DB::table('user_activities')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays(30))
            ->select('action', DB::raw('COUNT(*) as count'))
            ->groupBy('action')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->pluck('action')
            ->toArray();
    }

    /**
     * Get device patterns for user
     */
    protected function getDevicePatterns(int $userId): array
    {
        return DB::table('user_activities')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('device_fingerprint')
            ->select('device_fingerprint', DB::raw('COUNT(*) as count'))
            ->groupBy('device_fingerprint')
            ->orderBy('count', 'desc')
            ->limit(5)
            ->pluck('device_fingerprint')
            ->toArray();
    }

    /**
     * Get recent activity trend
     */
    protected function getRecentActivityTrend(int $userId): array
    {
        $lastWeek = DB::table('user_activities')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subWeek())
            ->count();

        $previousWeek = DB::table('user_activities')
            ->where('user_id', $userId)
            ->whereBetween('created_at', [now()->subWeeks(2), now()->subWeek()])
            ->count();

        $trendValue = $previousWeek > 0 ? ($lastWeek / $previousWeek) : 1.0;

        return [
            'is_trending' => $trendValue > 1.5 || $trendValue < 0.5,
            'trend_type' => $trendValue > 1.5 ? 'increasing' : ($trendValue < 0.5 ? 'decreasing' : 'stable'),
            'trend_value' => $trendValue,
            'period_start' => now()->subWeek(),
            'period_end' => now(),
        ];
    }

    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Store user activity job failed", [
            'user_id' => $this->activityData['user_id'] ?? null,
            'error' => $exception->getMessage(),
        ]);
    }
}