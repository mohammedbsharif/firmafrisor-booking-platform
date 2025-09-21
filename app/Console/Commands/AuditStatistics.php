<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLogger;
use App\Services\Audit\SecurityEventService;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\SecurityEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AuditStatistics extends Command
{
    protected $signature = 'audit:statistics
                          {--range=24h : Time range (1h, 6h, 24h, 7d, 30d)}
                          {--tenant= : Show statistics for specific tenant}
                          {--export= : Export to file (csv, json)}
                          {--detailed : Show detailed breakdown}';

    protected $description = 'Display audit log statistics and security metrics';

    protected AuditLogger $auditLogger;
    protected SecurityEventService $securityService;

    public function __construct(AuditLogger $auditLogger, SecurityEventService $securityService)
    {
        parent::__construct();
        $this->auditLogger = $auditLogger;
        $this->securityService = $securityService;
    }

    public function handle(): int
    {
        $range = $this->option('range');
        $tenant = $this->option('tenant');
        $export = $this->option('export');
        $detailed = $this->option('detailed');

        $hours = $this->parseTimeRange($range);

        try {
            if ($tenant) {
                $this->showSingleTenantStats($tenant, $hours, $detailed);
            } else {
                $this->showGlobalStats($hours, $detailed);
            }

            if ($export) {
                $this->exportStatistics($export, $hours);
            }

            return 0;

        } catch (\Exception $e) {
            $this->error('Failed to generate statistics: ' . $e->getMessage());
            return 1;
        }
    }

    protected function showGlobalStats(int $hours, bool $detailed): void
    {
        $this->info("Global Audit Statistics - Last {$this->option('range')}");
        $this->line(str_repeat('=', 60));

        // Get all tenants
        $tenants = \App\Models\Central\Tenant::all();

        $globalStats = [
            'total_tenants' => $tenants->count(),
            'total_events' => 0,
            'total_security_events' => 0,
            'total_users' => 0,
            'total_storage_mb' => 0,
        ];

        $tenantStats = [];

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);

                $auditStats = $this->auditLogger->getStatistics($hours);
                $securityStats = $this->securityService->getSecurityStatistics($hours);

                $tenantStat = [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'events' => $auditStats['total_events'],
                    'security_events' => $securityStats['total_events'],
                    'users' => $auditStats['unique_users'],
                ];

                $tenantStats[] = $tenantStat;

                $globalStats['total_events'] += $auditStats['total_events'];
                $globalStats['total_security_events'] += $securityStats['total_events'];
                $globalStats['total_users'] += $auditStats['unique_users'];

            } catch (\Exception $e) {
                $this->warn("Failed to get stats for tenant {$tenant->id}: " . $e->getMessage());
                continue;
            }
        }

        // Display global summary
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Tenants', number_format($globalStats['total_tenants'])],
                ['Total Events', number_format($globalStats['total_events'])],
                ['Security Events', number_format($globalStats['total_security_events'])],
                ['Active Users', number_format($globalStats['total_users'])],
                ['Events per Hour', number_format($globalStats['total_events'] / max($hours, 1), 2)],
            ]
        );

        if ($detailed) {
            $this->line("\nPer-Tenant Breakdown:");
            $this->table(
                ['Tenant ID', 'Name', 'Events', 'Security Events', 'Users'],
                array_map(function ($stat) {
                    return [
                        $stat['id'],
                        substr($stat['name'], 0, 20),
                        number_format($stat['events']),
                        number_format($stat['security_events']),
                        number_format($stat['users']),
                    ];
                }, $tenantStats)
            );
        }
    }

    protected function showSingleTenantStats(string $tenantId, int $hours, bool $detailed): void
    {
        $tenant = \App\Models\Central\Tenant::find($tenantId);
        if (!$tenant) {
            $this->error("Tenant {$tenantId} not found");
            return;
        }

        tenancy()->initialize($tenant);

        $this->info("Audit Statistics for {$tenant->name} - Last {$this->option('range')}");
        $this->line(str_repeat('=', 60));

        // Get audit statistics
        $auditStats = $this->auditLogger->getStatistics($hours);
        $securityStats = $this->securityService->getSecurityStatistics($hours);

        // Basic statistics
        $this->line("Overview:");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Events', number_format($auditStats['total_events'])],
                ['Security Events', number_format($securityStats['total_events'])],
                ['Unique Users', number_format($auditStats['unique_users'])],
                ['Unique IPs', number_format($auditStats['unique_ips'])],
                ['GDPR Events', number_format($auditStats['gdpr_events'])],
                ['Events per Hour', number_format($auditStats['total_events'] / max($hours, 1), 2)],
            ]
        );

        // Severity breakdown
        if (!empty($auditStats['by_severity'])) {
            $this->line("\nSeverity Distribution:");
            $severityTable = [];
            foreach ($auditStats['by_severity'] as $severity => $count) {
                $percentage = $auditStats['total_events'] > 0
                    ? ($count / $auditStats['total_events']) * 100
                    : 0;
                $severityTable[] = [
                    ucfirst($severity),
                    number_format($count),
                    number_format($percentage, 1) . '%'
                ];
            }
            $this->table(['Severity', 'Count', 'Percentage'], $severityTable);
        }

        // Category breakdown
        if (!empty($auditStats['by_category'])) {
            $this->line("\nCategory Distribution:");
            $categoryTable = [];
            foreach ($auditStats['by_category'] as $category => $count) {
                $percentage = $auditStats['total_events'] > 0
                    ? ($count / $auditStats['total_events']) * 100
                    : 0;
                $categoryTable[] = [
                    ucfirst(str_replace('_', ' ', $category)),
                    number_format($count),
                    number_format($percentage, 1) . '%'
                ];
            }
            $this->table(['Category', 'Count', 'Percentage'], $categoryTable);
        }

        // Security event details
        if (!empty($securityStats['by_type'])) {
            $this->line("\nSecurity Event Types:");
            $securityTable = [];
            foreach ($securityStats['by_type'] as $type => $count) {
                $securityTable[] = [
                    ucfirst(str_replace('_', ' ', $type)),
                    number_format($count)
                ];
            }
            $this->table(['Event Type', 'Count'], $securityTable);
        }

        if ($detailed) {
            $this->showDetailedStats($hours);
        }
    }

    protected function showDetailedStats(int $hours): void
    {
        $this->line("\nDetailed Analysis:");

        // Top users by activity
        $topUsers = AuditLog::join('users', 'audit_logs.user_id', '=', 'users.id')
            ->select([
                'users.full_name',
                'users.email',
                DB::raw('COUNT(*) as activity_count')
            ])
            ->where('audit_logs.created_at', '>=', now()->subHours($hours))
            ->groupBy('users.id', 'users.full_name', 'users.email')
            ->orderBy('activity_count', 'desc')
            ->limit(10)
            ->get();

        if ($topUsers->isNotEmpty()) {
            $this->line("\nMost Active Users:");
            $userTable = $topUsers->map(function ($user) {
                return [
                    substr($user->full_name ?: 'N/A', 0, 20),
                    substr($user->email, 0, 30),
                    number_format($user->activity_count)
                ];
            })->toArray();
            $this->table(['Name', 'Email', 'Activities'], $userTable);
        }

        // Top IP addresses
        $topIps = AuditLog::select([
                'ip_address',
                DB::raw('COUNT(*) as request_count'),
                DB::raw('COUNT(DISTINCT user_id) as unique_users')
            ])
            ->where('created_at', '>=', now()->subHours($hours))
            ->whereNotNull('ip_address')
            ->groupBy('ip_address')
            ->orderBy('request_count', 'desc')
            ->limit(10)
            ->get();

        if ($topIps->isNotEmpty()) {
            $this->line("\nTop IP Addresses:");
            $ipTable = $topIps->map(function ($ip) {
                return [
                    $ip->ip_address,
                    number_format($ip->request_count),
                    number_format($ip->unique_users)
                ];
            })->toArray();
            $this->table(['IP Address', 'Requests', 'Users'], $ipTable);
        }

        // Error analysis
        $errorAnalysis = AuditLog::select([
                'action',
                DB::raw('COUNT(*) as error_count')
            ])
            ->where('created_at', '>=', now()->subHours($hours))
            ->whereIn('severity', ['high', 'critical'])
            ->groupBy('action')
            ->orderBy('error_count', 'desc')
            ->limit(10)
            ->get();

        if ($errorAnalysis->isNotEmpty()) {
            $this->line("\nTop Error Actions:");
            $errorTable = $errorAnalysis->map(function ($error) {
                return [
                    $error->action,
                    number_format($error->error_count)
                ];
            })->toArray();
            $this->table(['Action', 'Errors'], $errorTable);
        }

        // Performance analysis
        $performanceStats = AuditLog::where('created_at', '>=', now()->subHours($hours))
            ->whereNotNull('execution_time_ms')
            ->selectRaw('
                AVG(execution_time_ms) as avg_time,
                MAX(execution_time_ms) as max_time,
                MIN(execution_time_ms) as min_time,
                COUNT(*) as total_requests
            ')
            ->first();

        if ($performanceStats && $performanceStats->total_requests > 0) {
            $this->line("\nPerformance Statistics:");
            $this->table(
                ['Metric', 'Value'],
                [
                    ['Average Response Time', number_format($performanceStats->avg_time, 2) . ' ms'],
                    ['Maximum Response Time', number_format($performanceStats->max_time, 2) . ' ms'],
                    ['Minimum Response Time', number_format($performanceStats->min_time, 2) . ' ms'],
                    ['Total Timed Requests', number_format($performanceStats->total_requests)],
                ]
            );
        }

        // Risk analysis
        $riskAnalysis = $this->getRiskAnalysis($hours);
        if (!empty($riskAnalysis)) {
            $this->line("\nRisk Analysis:");
            $this->table(
                ['Risk Factor', 'Count', 'Severity'],
                $riskAnalysis
            );
        }
    }

    protected function getRiskAnalysis(int $hours): array
    {
        $risks = [];

        // High-risk activities
        $suspiciousCount = AuditLog::where('created_at', '>=', now()->subHours($hours))
            ->where('category', 'security')
            ->count();

        if ($suspiciousCount > 0) {
            $risks[] = ['Security Events', $suspiciousCount, 'High'];
        }

        // Failed login attempts
        $failedLogins = SecurityEvent::where('event_type', SecurityEvent::EVENT_LOGIN_FAILED)
            ->where('occurred_at', '>=', now()->subHours($hours))
            ->count();

        if ($failedLogins > 10) {
            $risks[] = ['Failed Login Attempts', $failedLogins, 'Medium'];
        }

        // GDPR events without legal basis
        $gdprWithoutBasis = AuditLog::where('created_at', '>=', now()->subHours($hours))
            ->where('gdpr_relevant', true)
            ->whereNull('legal_basis')
            ->count();

        if ($gdprWithoutBasis > 0) {
            $risks[] = ['GDPR Events w/o Legal Basis', $gdprWithoutBasis, 'High'];
        }

        // Off-hours activity
        $offHoursActivity = AuditLog::where('created_at', '>=', now()->subHours($hours))
            ->whereRaw('HOUR(created_at) < 6 OR HOUR(created_at) > 22')
            ->count();

        if ($offHoursActivity > 50) {
            $risks[] = ['Off-Hours Activity', $offHoursActivity, 'Medium'];
        }

        return $risks;
    }

    protected function exportStatistics(string $format, int $hours): void
    {
        $this->info("Exporting statistics to {$format} format...");

        $auditStats = $this->auditLogger->getStatistics($hours);
        $securityStats = $this->securityService->getSecurityStatistics($hours);

        $data = [
            'generated_at' => now()->toISOString(),
            'time_range_hours' => $hours,
            'audit_statistics' => $auditStats,
            'security_statistics' => $securityStats,
        ];

        $filename = 'audit_statistics_' . now()->format('Y-m-d_H-i-s') . '.' . $format;

        switch ($format) {
            case 'json':
                file_put_contents(
                    $filename,
                    json_encode($data, JSON_PRETTY_PRINT)
                );
                break;

            case 'csv':
                $this->exportToCsv($data, $filename);
                break;

            default:
                $this->error("Unsupported export format: {$format}");
                return;
        }

        $this->info("Statistics exported to: {$filename}");
    }

    protected function exportToCsv(array $data, string $filename): void
    {
        $handle = fopen($filename, 'w');

        // Write headers
        fputcsv($handle, ['Metric', 'Value']);

        // Write audit statistics
        fputcsv($handle, ['Generated At', $data['generated_at']]);
        fputcsv($handle, ['Time Range (hours)', $data['time_range_hours']]);

        foreach ($data['audit_statistics'] as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $subKey => $subValue) {
                    fputcsv($handle, ["{$key}.{$subKey}", $subValue]);
                }
            } else {
                fputcsv($handle, [$key, $value]);
            }
        }

        fclose($handle);
    }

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
}