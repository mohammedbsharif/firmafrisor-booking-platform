<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\SecurityEventService;
use App\Services\Audit\LogRetentionService;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class AuditController extends Controller
{
    protected AuditLogger $auditLogger;
    protected SecurityEventService $securityService;
    protected LogRetentionService $retentionService;

    public function __construct(
        AuditLogger $auditLogger,
        SecurityEventService $securityService,
        LogRetentionService $retentionService
    ) {
        $this->auditLogger = $auditLogger;
        $this->securityService = $securityService;
        $this->retentionService = $retentionService;
    }

    /**
     * Display the audit dashboard
     */
    public function dashboard(Request $request)
    {
        $timeRange = $request->get('range', '24h');
        $hours = $this->parseTimeRange($timeRange);

        $statistics = $this->getAuditStatistics($hours);
        $securityStats = $this->securityService->getSecurityStatistics($hours);
        $recentEvents = $this->getRecentSecurityEvents();
        $riskUsers = $this->getHighRiskUsers();
        $charts = $this->getChartData($hours);

        return view('admin.audit.dashboard', compact(
            'statistics',
            'securityStats',
            'recentEvents',
            'riskUsers',
            'charts',
            'timeRange'
        ));
    }

    /**
     * Search audit logs
     */
    public function search(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'user_id' => 'nullable|integer',
            'category' => 'nullable|string',
            'severity' => 'nullable|array',
            'action' => 'nullable|string',
            'model_type' => 'nullable|string',
            'ip_address' => 'nullable|string',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'search' => 'nullable|string',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $results = $this->auditLogger->search($filters, $filters['per_page'] ?? 50);

        return response()->json([
            'success' => true,
            'data' => $results->items(),
            'pagination' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
            ],
        ]);
    }

    /**
     * Get audit log details
     */
    public function show(AuditLog $auditLog): JsonResponse
    {
        $auditLog->load('user');

        $relatedEvents = AuditLog::where('session_id', $auditLog->session_id)
            ->where('id', '!=', $auditLog->id)
            ->orderBy('created_at')
            ->get();

        $userContext = null;
        if ($auditLog->user_id) {
            $userContext = $this->getUserContext($auditLog->user_id);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'audit_log' => $auditLog,
                'related_events' => $relatedEvents,
                'user_context' => $userContext,
            ],
        ]);
    }

    /**
     * Export audit logs
     */
    public function export(Request $request)
    {
        $filters = $request->validate([
            'format' => 'required|in:csv,xlsx,json',
            'user_id' => 'nullable|integer',
            'category' => 'nullable|string',
            'severity' => 'nullable|array',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        // Log the export action
        $this->auditLogger->logDataAccess(
            'audit_logs',
            'compliance_export',
            [
                'filters' => $filters,
                'legal_basis' => 'legitimate_interest',
                'export_format' => $filters['format'],
            ]
        );

        // Generate export
        $query = AuditLog::query();

        // Apply filters
        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (!empty($filters['severity'])) {
            $query->whereIn('severity', $filters['severity']);
        }

        if (!empty($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        $auditLogs = $query->orderBy('created_at', 'desc')->get();

        return $this->generateExport($auditLogs, $filters['format']);
    }

    /**
     * Get security alerts
     */
    public function securityAlerts(Request $request): JsonResponse
    {
        $alerts = DB::table('security_alerts')
            ->leftJoin('users', 'security_alerts.user_id', '=', 'users.id')
            ->select([
                'security_alerts.*',
                'users.full_name as user_name',
                'users.email as user_email'
            ])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $alerts,
        ]);
    }

    /**
     * Update security alert status
     */
    public function updateAlert(Request $request, int $alertId): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:open,investigating,resolved,false_positive',
            'investigation_notes' => 'nullable|string',
            'assigned_to' => 'nullable|integer|exists:users,id',
        ]);

        $alert = DB::table('security_alerts')->where('id', $alertId)->first();

        if (!$alert) {
            return response()->json(['success' => false, 'message' => 'Alert not found'], 404);
        }

        $updateData = [
            'status' => $validated['status'],
            'investigation_notes' => $validated['investigation_notes'],
            'assigned_to' => $validated['assigned_to'],
            'updated_at' => now(),
        ];

        if ($validated['status'] === 'investigating' && $alert->status === 'open') {
            $updateData['acknowledged_at'] = now();
        }

        if (in_array($validated['status'], ['resolved', 'false_positive'])) {
            $updateData['resolved_at'] = now();
        }

        DB::table('security_alerts')->where('id', $alertId)->update($updateData);

        // Log the alert update
        $this->auditLogger->logAdministrativeAction(
            'security_alert_updated',
            "Updated security alert #{$alertId} to {$validated['status']}",
            [
                'alert_id' => $alertId,
                'previous_status' => $alert->status,
                'new_status' => $validated['status'],
            ]
        );

        return response()->json(['success' => true]);
    }

    /**
     * Get user activity report
     */
    public function userActivity(Request $request, int $userId): JsonResponse
    {
        $user = User::findOrFail($userId);

        $timeRange = $request->get('range', '7d');
        $hours = $this->parseTimeRange($timeRange);

        $activities = DB::table('user_activities')
            ->where('user_id', $userId)
            ->where('created_at', '>=', now()->subHours($hours))
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        $statistics = [
            'total_activities' => DB::table('user_activities')
                ->where('user_id', $userId)
                ->where('created_at', '>=', now()->subHours($hours))
                ->count(),
            'unique_ips' => DB::table('user_activities')
                ->where('user_id', $userId)
                ->where('created_at', '>=', now()->subHours($hours))
                ->distinct('ip_address')
                ->count(),
            'anomalies' => DB::table('activity_anomalies')
                ->where('user_id', $userId)
                ->where('detected_at', '>=', now()->subHours($hours))
                ->count(),
            'risk_score' => DB::table('user_risk_profiles')
                ->where('user_id', $userId)
                ->value('risk_score') ?? 0,
        ];

        $riskProfile = DB::table('user_risk_profiles')
            ->where('user_id', $userId)
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'activities' => $activities,
                'statistics' => $statistics,
                'risk_profile' => $riskProfile,
            ],
        ]);
    }

    /**
     * Get compliance report
     */
    public function complianceReport(Request $request): JsonResponse
    {
        $framework = $request->get('framework', 'GDPR');
        $timeRange = $request->get('range', '30d');
        $hours = $this->parseTimeRange($timeRange);

        $events = DB::table('compliance_events')
            ->where('framework', $framework)
            ->where('created_at', '>=', now()->subHours($hours))
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        $statistics = [
            'total_events' => DB::table('compliance_events')
                ->where('framework', $framework)
                ->where('created_at', '>=', now()->subHours($hours))
                ->count(),
            'compliant' => DB::table('compliance_events')
                ->where('framework', $framework)
                ->where('compliance_status', 'compliant')
                ->where('created_at', '>=', now()->subHours($hours))
                ->count(),
            'non_compliant' => DB::table('compliance_events')
                ->where('framework', $framework)
                ->where('compliance_status', 'non_compliant')
                ->where('created_at', '>=', now()->subHours($hours))
                ->count(),
            'review_required' => DB::table('compliance_events')
                ->where('framework', $framework)
                ->where('compliance_status', 'review_required')
                ->where('created_at', '>=', now()->subHours($hours))
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'events' => $events,
                'statistics' => $statistics,
                'framework' => $framework,
            ],
        ]);
    }

    /**
     * Get threat intelligence
     */
    public function threatIntelligence(Request $request): JsonResponse
    {
        $threats = DB::table('threat_intelligence')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                      ->orWhere('expires_at', '>', now());
            })
            ->orderBy('confidence', 'desc')
            ->orderBy('last_seen', 'desc')
            ->paginate(50);

        $statistics = [
            'total_threats' => DB::table('threat_intelligence')
                ->where('is_active', true)
                ->count(),
            'by_type' => DB::table('threat_intelligence')
                ->where('is_active', true)
                ->select('threat_type', DB::raw('count(*) as count'))
                ->groupBy('threat_type')
                ->pluck('count', 'threat_type')
                ->toArray(),
            'high_confidence' => DB::table('threat_intelligence')
                ->where('is_active', true)
                ->where('confidence', '>=', 0.8)
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'threats' => $threats,
                'statistics' => $statistics,
            ],
        ]);
    }

    /**
     * Get system performance metrics
     */
    public function performanceMetrics(Request $request): JsonResponse
    {
        $timeRange = $request->get('range', '24h');
        $hours = $this->parseTimeRange($timeRange);

        $metrics = [
            'audit_log_rate' => $this->getAuditLogRate($hours),
            'average_response_time' => $this->getAverageResponseTime($hours),
            'error_rate' => $this->getErrorRate($hours),
            'storage_usage' => $this->retentionService->getRetentionStatistics()['storage_usage'],
            'top_endpoints' => $this->getTopEndpoints($hours),
            'database_performance' => $this->getDatabasePerformance(),
        ];

        return response()->json([
            'success' => true,
            'data' => $metrics,
        ]);
    }

    /**
     * Trigger retention cleanup
     */
    public function triggerRetention(Request $request): JsonResponse
    {
        try {
            $results = $this->retentionService->executeRetention();

            $this->auditLogger->logAdministrativeAction(
                'retention_cleanup_triggered',
                'Manual retention cleanup executed',
                ['results' => $results]
            );

            return response()->json([
                'success' => true,
                'data' => $results,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Retention cleanup failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Helper methods
     */

    protected function parseTimeRange(string $range): int
    {
        return match($range) {
            '1h' => 1,
            '6h' => 6,
            '24h' => 24,
            '7d' => 24 * 7,
            '30d' => 24 * 30,
            '90d' => 24 * 90,
            default => 24,
        };
    }

    protected function getAuditStatistics(int $hours): array
    {
        return $this->auditLogger->getStatistics($hours);
    }

    protected function getRecentSecurityEvents(): array
    {
        return SecurityEvent::with('user')
            ->orderBy('occurred_at', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    protected function getHighRiskUsers(): array
    {
        return DB::table('user_risk_profiles')
            ->join('users', 'user_risk_profiles.user_id', '=', 'users.id')
            ->select([
                'users.id',
                'users.full_name',
                'users.email',
                'user_risk_profiles.risk_score',
                'user_risk_profiles.risk_level',
                'user_risk_profiles.last_anomaly_at',
            ])
            ->where('user_risk_profiles.risk_score', '>', 0.5)
            ->orderBy('user_risk_profiles.risk_score', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    protected function getChartData(int $hours): array
    {
        $interval = $hours > 168 ? 'day' : 'hour'; // Use daily intervals for > 1 week

        return [
            'activity_timeline' => $this->getActivityTimeline($hours, $interval),
            'severity_distribution' => $this->getSeverityDistribution($hours),
            'category_breakdown' => $this->getCategoryBreakdown($hours),
            'user_activity' => $this->getTopActiveUsers($hours),
        ];
    }

    protected function getActivityTimeline(int $hours, string $interval): array
    {
        $format = $interval === 'day' ? '%Y-%m-%d' : '%Y-%m-%d %H:00:00';

        return AuditLog::selectRaw("DATE_FORMAT(created_at, '{$format}') as period, COUNT(*) as count")
            ->where('created_at', '>=', now()->subHours($hours))
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->toArray();
    }

    protected function getSeverityDistribution(int $hours): array
    {
        return AuditLog::selectRaw('severity, COUNT(*) as count')
            ->where('created_at', '>=', now()->subHours($hours))
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();
    }

    protected function getCategoryBreakdown(int $hours): array
    {
        return AuditLog::selectRaw('category, COUNT(*) as count')
            ->where('created_at', '>=', now()->subHours($hours))
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();
    }

    protected function getTopActiveUsers(int $hours): array
    {
        return AuditLog::join('users', 'audit_logs.user_id', '=', 'users.id')
            ->selectRaw('users.full_name, users.email, COUNT(*) as activity_count')
            ->where('audit_logs.created_at', '>=', now()->subHours($hours))
            ->groupBy('users.id', 'users.full_name', 'users.email')
            ->orderBy('activity_count', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    protected function getUserContext(int $userId): array
    {
        return [
            'recent_logins' => SecurityEvent::where('user_id', $userId)
                ->where('event_type', SecurityEvent::EVENT_LOGIN)
                ->where('occurred_at', '>=', now()->subDays(7))
                ->orderBy('occurred_at', 'desc')
                ->limit(5)
                ->get()
                ->toArray(),
            'failed_attempts' => SecurityEvent::where('user_id', $userId)
                ->where('event_type', SecurityEvent::EVENT_LOGIN_FAILED)
                ->where('occurred_at', '>=', now()->subDays(7))
                ->count(),
            'risk_profile' => DB::table('user_risk_profiles')
                ->where('user_id', $userId)
                ->first(),
        ];
    }

    protected function generateExport($auditLogs, string $format)
    {
        // Implementation depends on your export library
        // This is a simplified example
        switch ($format) {
            case 'json':
                return response()->json($auditLogs);
            case 'csv':
                // Implement CSV export
                break;
            case 'xlsx':
                // Implement Excel export
                break;
        }
    }

    protected function getAuditLogRate(int $hours): array
    {
        $total = AuditLog::where('created_at', '>=', now()->subHours($hours))->count();
        $rate = $hours > 0 ? $total / $hours : 0;

        return [
            'total' => $total,
            'rate_per_hour' => round($rate, 2),
        ];
    }

    protected function getAverageResponseTime(int $hours): float
    {
        return AuditLog::where('created_at', '>=', now()->subHours($hours))
            ->whereNotNull('execution_time_ms')
            ->avg('execution_time_ms') ?? 0;
    }

    protected function getErrorRate(int $hours): float
    {
        $total = AuditLog::where('created_at', '>=', now()->subHours($hours))->count();
        $errors = AuditLog::where('created_at', '>=', now()->subHours($hours))
            ->whereIn('severity', ['high', 'critical'])
            ->count();

        return $total > 0 ? ($errors / $total) * 100 : 0;
    }

    protected function getTopEndpoints(int $hours): array
    {
        return AuditLog::selectRaw('route, COUNT(*) as count')
            ->where('created_at', '>=', now()->subHours($hours))
            ->whereNotNull('route')
            ->groupBy('route')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->pluck('count', 'route')
            ->toArray();
    }

    protected function getDatabasePerformance(): array
    {
        // Simplified database performance metrics
        return [
            'query_time_avg' => 0, // Would need to implement query time tracking
            'connections_active' => 0, // Would query database connection status
            'table_sizes' => [], // Would query information_schema
        ];
    }
}