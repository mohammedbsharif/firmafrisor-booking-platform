<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tenant\LoginAttempt;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\UserSession;
use App\Models\Tenant\PasswordHistory;
use Carbon\Carbon;

class CleanupAuthData extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'auth:cleanup
                           {--dry-run : Show what would be deleted without actually deleting}
                           {--tenant= : Specific tenant to clean up}
                           {--force : Force cleanup without confirmation}';

    /**
     * The console command description.
     */
    protected $description = 'Clean up old authentication data (login attempts, sessions, security events, password history)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $isDryRun = $this->option('dry-run');
        $tenantId = $this->option('tenant');
        $force = $this->option('force');

        $this->info('Starting authentication data cleanup...');

        if ($isDryRun) {
            $this->warn('DRY RUN MODE - No data will be deleted');
        }

        if (!$force && !$isDryRun) {
            if (!$this->confirm('This will permanently delete old authentication data. Continue?')) {
                $this->info('Operation cancelled.');
                return 0;
            }
        }

        $this->newLine();

        // Clean up expired sessions
        $this->cleanupExpiredSessions($isDryRun);

        // Clean up old login attempts
        $this->cleanupOldLoginAttempts($isDryRun);

        // Clean up old security events
        $this->cleanupOldSecurityEvents($isDryRun);

        // Clean up old password history
        $this->cleanupOldPasswordHistory($isDryRun);

        $this->newLine();
        $this->info('Authentication data cleanup completed!');

        return 0;
    }

    /**
     * Clean up expired sessions
     */
    protected function cleanupExpiredSessions(bool $isDryRun): void
    {
        $this->task('Cleaning up expired sessions', function () use ($isDryRun) {
            $query = UserSession::expired();

            $count = $query->count();

            if ($count === 0) {
                $this->info('  No expired sessions found.');
                return;
            }

            if (!$isDryRun) {
                $deleted = $query->delete();
                $this->info("  Deleted {$deleted} expired sessions.");
            } else {
                $this->info("  Would delete {$count} expired sessions.");
            }
        });

        // Also clean up old sessions (keep only recent ones per user)
        $this->task('Cleaning up old user sessions', function () use ($isDryRun) {
            $totalDeleted = 0;
            $keepCount = config('auth_security.sessions.cleanup_keep_count', 10);

            // Get all users with sessions
            $usersWithSessions = UserSession::select('user_id')
                ->distinct()
                ->pluck('user_id');

            foreach ($usersWithSessions as $userId) {
                if (!$isDryRun) {
                    $deleted = UserSession::cleanupOldSessions($userId, $keepCount);
                    $totalDeleted += $deleted;
                } else {
                    $keepIds = UserSession::where('user_id', $userId)
                        ->orderBy('last_activity', 'desc')
                        ->limit($keepCount)
                        ->pluck('id');

                    $wouldDelete = UserSession::where('user_id', $userId)
                        ->whereNotIn('id', $keepIds)
                        ->count();

                    $totalDeleted += $wouldDelete;
                }
            }

            if (!$isDryRun) {
                $this->info("  Deleted {$totalDeleted} old user sessions.");
            } else {
                $this->info("  Would delete {$totalDeleted} old user sessions.");
            }
        });
    }

    /**
     * Clean up old login attempts
     */
    protected function cleanupOldLoginAttempts(bool $isDryRun): void
    {
        $this->task('Cleaning up old login attempts', function () use ($isDryRun) {
            $retentionDays = config('auth_security.audit.cleanup.login_attempts_days', 30);
            $cutoffDate = Carbon::now()->subDays($retentionDays);

            $query = LoginAttempt::where('attempted_at', '<', $cutoffDate);
            $count = $query->count();

            if ($count === 0) {
                $this->info("  No login attempts older than {$retentionDays} days found.");
                return;
            }

            if (!$isDryRun) {
                $deleted = $query->delete();
                $this->info("  Deleted {$deleted} login attempts older than {$retentionDays} days.");
            } else {
                $this->info("  Would delete {$count} login attempts older than {$retentionDays} days.");
            }
        });
    }

    /**
     * Clean up old security events
     */
    protected function cleanupOldSecurityEvents(bool $isDryRun): void
    {
        $this->task('Cleaning up old security events', function () use ($isDryRun) {
            $retentionDays = config('auth_security.audit.cleanup.security_events_days', 90);
            $cutoffDate = Carbon::now()->subDays($retentionDays);

            $query = SecurityEvent::where('occurred_at', '<', $cutoffDate);
            $count = $query->count();

            if ($count === 0) {
                $this->info("  No security events older than {$retentionDays} days found.");
                return;
            }

            if (!$isDryRun) {
                $deleted = $query->delete();
                $this->info("  Deleted {$deleted} security events older than {$retentionDays} days.");
            } else {
                $this->info("  Would delete {$count} security events older than {$retentionDays} days.");
            }
        });
    }

    /**
     * Clean up old password history
     */
    protected function cleanupOldPasswordHistory(bool $isDryRun): void
    {
        $this->task('Cleaning up old password history', function () use ($isDryRun) {
            $retentionDays = config('auth_security.audit.cleanup.password_history_days', 365);
            $cutoffDate = Carbon::now()->subDays($retentionDays);
            $keepCount = config('auth_security.passwords.history.count', 5);

            $totalDeleted = 0;

            // Get all users with password history
            $usersWithHistory = PasswordHistory::select('user_id')
                ->distinct()
                ->pluck('user_id');

            foreach ($usersWithHistory as $userId) {
                // Keep recent passwords regardless of age
                $keepIds = PasswordHistory::where('user_id', $userId)
                    ->orderBy('created_at', 'desc')
                    ->limit($keepCount)
                    ->pluck('id');

                // Delete old passwords beyond retention period (excluding recent ones)
                $query = PasswordHistory::where('user_id', $userId)
                    ->where('created_at', '<', $cutoffDate)
                    ->whereNotIn('id', $keepIds);

                if (!$isDryRun) {
                    $deleted = $query->delete();
                    $totalDeleted += $deleted;
                } else {
                    $count = $query->count();
                    $totalDeleted += $count;
                }
            }

            if (!$isDryRun) {
                $this->info("  Deleted {$totalDeleted} old password history entries.");
            } else {
                $this->info("  Would delete {$totalDeleted} old password history entries.");
            }
        });
    }
}