<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tenant\LoginAttempt;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\UserSession;
use App\Models\Tenant\User;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\PasswordService;
use Carbon\Carbon;

class AuthStats extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'auth:stats
                           {--period=24 : Time period in hours for statistics}
                           {--format=table : Output format (table, json, csv)}
                           {--tenant= : Specific tenant to analyze}
                           {--export= : Export to file}';

    /**
     * The console command description.
     */
    protected $description = 'Generate authentication system statistics and security reports';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $period = (int) $this->option('period');
        $format = $this->option('format');
        $tenant = $this->option('tenant');
        $exportFile = $this->option('export');

        $this->info("Generating authentication statistics for the last {$period} hours...");
        $this->newLine();

        // Gather statistics
        $stats = $this->gatherStatistics($period);

        // Display statistics
        switch ($format) {
            case 'json':
                $output = json_encode($stats, JSON_PRETTY_PRINT);
                break;
            case 'csv':
                $output = $this->formatAsCSV($stats);
                break;
            default:
                $this->displayAsTable($stats);
                $output = null;
                break;
        }

        // Export to file if requested
        if ($exportFile && $output) {
            file_put_contents($exportFile, $output);
            $this->info("Statistics exported to: {$exportFile}");
        } elseif ($output) {
            $this->line($output);
        }

        return 0;
    }

    /**
     * Gather authentication statistics
     */
    protected function gatherStatistics(int $hours): array
    {
        $startTime = Carbon::now()->subHours($hours);

        return [
            'period' => [
                'hours' => $hours,
                'start_time' => $startTime->toISOString(),
                'end_time' => Carbon::now()->toISOString(),
            ],
            'login_attempts' => $this->getLoginAttemptStats($startTime),
            'security_events' => $this->getSecurityEventStats($startTime),
            'sessions' => $this->getSessionStats($startTime),
            'users' => $this->getUserStats($startTime),
            'security_summary' => $this->getSecuritySummary($startTime),
        ];
    }

    /**
     * Get login attempt statistics
     */
    protected function getLoginAttemptStats(Carbon $startTime): array
    {
        $totalAttempts = LoginAttempt::where('attempted_at', '>=', $startTime)->count();
        $successfulAttempts = LoginAttempt::successful()->where('attempted_at', '>=', $startTime)->count();
        $failedAttempts = LoginAttempt::failed()->where('attempted_at', '>=', $startTime)->count();
        $blockedAttempts = LoginAttempt::blocked()->where('attempted_at', '>=', $startTime)->count();
        $twoFactorAttempts = LoginAttempt::where('attempted_at', '>=', $startTime)
            ->where('status', 'two_factor_required')
            ->count();

        $uniqueIps = LoginAttempt::where('attempted_at', '>=', $startTime)
            ->distinct('ip_address')
            ->count();

        $uniqueEmails = LoginAttempt::where('attempted_at', '>=', $startTime)
            ->distinct('email')
            ->count();

        return [
            'total_attempts' => $totalAttempts,
            'successful_attempts' => $successfulAttempts,
            'failed_attempts' => $failedAttempts,
            'blocked_attempts' => $blockedAttempts,
            'two_factor_attempts' => $twoFactorAttempts,
            'unique_ips' => $uniqueIps,
            'unique_emails' => $uniqueEmails,
            'success_rate' => $totalAttempts > 0 ? round(($successfulAttempts / $totalAttempts) * 100, 2) : 0,
            'failure_rate' => $totalAttempts > 0 ? round(($failedAttempts / $totalAttempts) * 100, 2) : 0,
        ];
    }

    /**
     * Get security event statistics
     */
    protected function getSecurityEventStats(Carbon $startTime): array
    {
        $totalEvents = SecurityEvent::where('occurred_at', '>=', $startTime)->count();

        $eventsByType = SecurityEvent::where('occurred_at', '>=', $startTime)
            ->selectRaw('event_type, COUNT(*) as count')
            ->groupBy('event_type')
            ->pluck('count', 'event_type')
            ->toArray();

        $eventsBySeverity = SecurityEvent::where('occurred_at', '>=', $startTime)
            ->selectRaw('severity, COUNT(*) as count')
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        $highSeverityEvents = SecurityEvent::where('occurred_at', '>=', $startTime)
            ->where('severity', 'high')
            ->count();

        return [
            'total_events' => $totalEvents,
            'events_by_type' => $eventsByType,
            'events_by_severity' => $eventsBySeverity,
            'high_severity_events' => $highSeverityEvents,
        ];
    }

    /**
     * Get session statistics
     */
    protected function getSessionStats(Carbon $startTime): array
    {
        $activeSessions = UserSession::active()->count();
        $expiredSessions = UserSession::expired()->count();
        $newSessions = UserSession::where('created_at', '>=', $startTime)->count();

        $avgSessionDuration = UserSession::where('created_at', '>=', $startTime)
            ->whereNotNull('last_activity')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, created_at, last_activity)) as avg_duration')
            ->value('avg_duration');

        return [
            'active_sessions' => $activeSessions,
            'expired_sessions' => $expiredSessions,
            'new_sessions' => $newSessions,
            'avg_session_duration_minutes' => $avgSessionDuration ? round($avgSessionDuration, 2) : null,
        ];
    }

    /**
     * Get user statistics
     */
    protected function getUserStats(Carbon $startTime): array
    {
        $totalUsers = User::count();
        $activeUsers = User::where('is_active', true)->count();
        $lockedUsers = User::where('account_locked', true)->count();
        $usersWithTwoFactor = User::where('two_factor_enabled', true)->count();
        $usersRequiringTwoFactor = User::where('require_2fa', true)->count();

        $recentlyLoggedIn = User::where('last_login_at', '>=', $startTime)->count();

        return [
            'total_users' => $totalUsers,
            'active_users' => $activeUsers,
            'locked_users' => $lockedUsers,
            'users_with_2fa' => $usersWithTwoFactor,
            'users_requiring_2fa' => $usersRequiringTwoFactor,
            'recently_logged_in' => $recentlyLoggedIn,
            '2fa_adoption_rate' => $totalUsers > 0 ? round(($usersWithTwoFactor / $totalUsers) * 100, 2) : 0,
        ];
    }

    /**
     * Get security summary
     */
    protected function getSecuritySummary(Carbon $startTime): array
    {
        $suspiciousIps = LoginAttempt::where('attempted_at', '>=', $startTime)
            ->failed()
            ->selectRaw('ip_address, COUNT(*) as failed_attempts')
            ->groupBy('ip_address')
            ->having('failed_attempts', '>', 5)
            ->count();

        $accountsWithMultipleFailures = LoginAttempt::where('attempted_at', '>=', $startTime)
            ->failed()
            ->selectRaw('email, COUNT(*) as failed_attempts')
            ->groupBy('email')
            ->having('failed_attempts', '>', 3)
            ->count();

        $passwordChanges = SecurityEvent::where('occurred_at', '>=', $startTime)
            ->where('event_type', 'password_changed')
            ->count();

        $twoFactorSetups = SecurityEvent::where('occurred_at', '>=', $startTime)
            ->where('event_type', '2fa_enabled')
            ->count();

        return [
            'suspicious_ips' => $suspiciousIps,
            'accounts_with_multiple_failures' => $accountsWithMultipleFailures,
            'password_changes' => $passwordChanges,
            '2fa_setups' => $twoFactorSetups,
        ];
    }

    /**
     * Display statistics as a table
     */
    protected function displayAsTable(array $stats): void
    {
        // Login Attempts Table
        $this->info('📊 Login Attempts');
        $this->table(
            ['Metric', 'Count', 'Percentage'],
            [
                ['Total Attempts', $stats['login_attempts']['total_attempts'], '100%'],
                ['Successful', $stats['login_attempts']['successful_attempts'], $stats['login_attempts']['success_rate'] . '%'],
                ['Failed', $stats['login_attempts']['failed_attempts'], $stats['login_attempts']['failure_rate'] . '%'],
                ['Blocked', $stats['login_attempts']['blocked_attempts'], '-'],
                ['2FA Required', $stats['login_attempts']['two_factor_attempts'], '-'],
                ['Unique IPs', $stats['login_attempts']['unique_ips'], '-'],
                ['Unique Emails', $stats['login_attempts']['unique_emails'], '-'],
            ]
        );

        $this->newLine();

        // Security Events Table
        $this->info('🔒 Security Events');
        $securityRows = [
            ['Total Events', $stats['security_events']['total_events'], '-'],
            ['High Severity', $stats['security_events']['high_severity_events'], '-'],
        ];

        foreach ($stats['security_events']['events_by_type'] as $type => $count) {
            $securityRows[] = [ucfirst(str_replace('_', ' ', $type)), $count, '-'];
        }

        $this->table(['Event Type', 'Count', 'Notes'], $securityRows);

        $this->newLine();

        // User Statistics Table
        $this->info('👥 User Statistics');
        $this->table(
            ['Metric', 'Count', 'Percentage'],
            [
                ['Total Users', $stats['users']['total_users'], '100%'],
                ['Active Users', $stats['users']['active_users'], '-'],
                ['Locked Users', $stats['users']['locked_users'], '-'],
                ['Users with 2FA', $stats['users']['users_with_2fa'], $stats['users']['2fa_adoption_rate'] . '%'],
                ['Recently Logged In', $stats['users']['recently_logged_in'], '-'],
            ]
        );

        $this->newLine();

        // Security Summary
        $this->info('⚠️  Security Summary');
        $this->table(
            ['Security Indicator', 'Count', 'Status'],
            [
                ['Suspicious IPs', $stats['security_summary']['suspicious_ips'], $stats['security_summary']['suspicious_ips'] > 0 ? '⚠️' : '✅'],
                ['Accounts with Multiple Failures', $stats['security_summary']['accounts_with_multiple_failures'], $stats['security_summary']['accounts_with_multiple_failures'] > 0 ? '⚠️' : '✅'],
                ['Password Changes', $stats['security_summary']['password_changes'], '📊'],
                ['2FA Setups', $stats['security_summary']['2fa_setups'], '📊'],
            ]
        );
    }

    /**
     * Format statistics as CSV
     */
    protected function formatAsCSV(array $stats): string
    {
        $csv = "Metric,Value,Notes\n";

        // Flatten the stats array for CSV
        $flatStats = [];
        $this->flattenArray($stats, $flatStats);

        foreach ($flatStats as $key => $value) {
            $csv .= '"' . str_replace('"', '""', $key) . '","' . str_replace('"', '""', $value) . '",""' . "\n";
        }

        return $csv;
    }

    /**
     * Flatten nested array for CSV output
     */
    protected function flattenArray(array $array, array &$result, string $prefix = ''): void
    {
        foreach ($array as $key => $value) {
            $newKey = $prefix ? $prefix . '.' . $key : $key;

            if (is_array($value)) {
                $this->flattenArray($value, $result, $newKey);
            } else {
                $result[$newKey] = $value;
            }
        }
    }
}