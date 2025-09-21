<?php

namespace App\Console\Commands;

use App\Services\Audit\LogRetentionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AuditRetentionCleanup extends Command
{
    protected $signature = 'audit:retention-cleanup
                          {--dry-run : Show what would be cleaned up without actually doing it}
                          {--force : Force cleanup without confirmation}
                          {--tenant= : Run for specific tenant only}';

    protected $description = 'Clean up old audit logs according to retention policies';

    protected LogRetentionService $retentionService;

    public function __construct(LogRetentionService $retentionService)
    {
        parent::__construct();
        $this->retentionService = $retentionService;
    }

    public function handle(): int
    {
        $this->info('Starting audit log retention cleanup...');

        $dryRun = $this->option('dry-run');
        $force = $this->option('force');
        $tenant = $this->option('tenant');

        if ($dryRun) {
            $this->warn('DRY RUN MODE - No data will be deleted');
        }

        try {
            if ($tenant) {
                $this->handleSingleTenant($tenant, $dryRun, $force);
            } else {
                $this->handleAllTenants($dryRun, $force);
            }

            $this->info('Audit log retention cleanup completed successfully');
            return 0;

        } catch (\Exception $e) {
            $this->error('Failed to complete retention cleanup: ' . $e->getMessage());
            Log::error('Audit retention cleanup failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return 1;
        }
    }

    protected function handleAllTenants(bool $dryRun, bool $force): void
    {
        // Get all tenants
        $tenants = \App\Models\Central\Tenant::all();

        $this->info("Found {$tenants->count()} tenants to process");

        foreach ($tenants as $tenant) {
            $this->info("Processing tenant: {$tenant->id} ({$tenant->name})");

            try {
                $this->handleSingleTenant($tenant->id, $dryRun, $force);
            } catch (\Exception $e) {
                $this->error("Failed to process tenant {$tenant->id}: " . $e->getMessage());
                continue;
            }
        }
    }

    protected function handleSingleTenant(string $tenantId, bool $dryRun, bool $force): void
    {
        // Switch to tenant context
        $tenant = \App\Models\Central\Tenant::find($tenantId);
        if (!$tenant) {
            throw new \Exception("Tenant {$tenantId} not found");
        }

        tenancy()->initialize($tenant);

        // Get retention statistics before cleanup
        $beforeStats = $this->retentionService->getRetentionStatistics();

        $this->line("Current statistics for tenant {$tenantId}:");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Audit Logs', number_format($beforeStats['current_counts']['audit_logs'])],
                ['Security Events', number_format($beforeStats['current_counts']['security_events'])],
                ['Login Attempts', number_format($beforeStats['current_counts']['login_attempts'])],
                ['Database Size (MB)', number_format($beforeStats['storage_usage']['database_size_mb'], 2)],
                ['Archive Size (MB)', number_format($beforeStats['storage_usage']['archive_size_mb'], 2)],
            ]
        );

        if (!$force && !$dryRun) {
            if (!$this->confirm("Proceed with cleanup for tenant {$tenantId}?")) {
                $this->info("Skipping tenant {$tenantId}");
                return;
            }
        }

        if (!$dryRun) {
            // Execute retention cleanup
            $results = $this->retentionService->executeRetention();

            $this->displayResults($results);

            // Get statistics after cleanup
            $afterStats = $this->retentionService->getRetentionStatistics();

            $this->line("\nCleanup summary for tenant {$tenantId}:");
            $this->table(
                ['Type', 'Before', 'After', 'Difference'],
                [
                    [
                        'Audit Logs',
                        number_format($beforeStats['current_counts']['audit_logs']),
                        number_format($afterStats['current_counts']['audit_logs']),
                        number_format($beforeStats['current_counts']['audit_logs'] - $afterStats['current_counts']['audit_logs'])
                    ],
                    [
                        'Security Events',
                        number_format($beforeStats['current_counts']['security_events']),
                        number_format($afterStats['current_counts']['security_events']),
                        number_format($beforeStats['current_counts']['security_events'] - $afterStats['current_counts']['security_events'])
                    ],
                    [
                        'Database Size (MB)',
                        number_format($beforeStats['storage_usage']['database_size_mb'], 2),
                        number_format($afterStats['storage_usage']['database_size_mb'], 2),
                        number_format($beforeStats['storage_usage']['database_size_mb'] - $afterStats['storage_usage']['database_size_mb'], 2)
                    ],
                ]
            );
        } else {
            $this->info("DRY RUN: Would execute retention cleanup for tenant {$tenantId}");
        }
    }

    protected function displayResults(array $results): void
    {
        $this->info("\nRetention cleanup results:");

        // Audit logs results
        if (isset($results['audit_logs'])) {
            $auditResults = $results['audit_logs'];
            $this->line("Audit Logs:");
            $this->line("  - Processed: " . number_format($auditResults['total_processed']));
            $this->line("  - Archived: " . number_format($auditResults['archived']));
            $this->line("  - Deleted: " . number_format($auditResults['deleted']));
            $this->line("  - Retained: " . number_format($auditResults['retained']));
        }

        // Security events results
        if (isset($results['security_events'])) {
            $securityResults = $results['security_events'];
            $this->line("Security Events:");
            $this->line("  - Processed: " . number_format($securityResults['total_processed']));
            $this->line("  - Archived: " . number_format($securityResults['archived']));
            $this->line("  - Deleted: " . number_format($securityResults['deleted']));
            $this->line("  - Retained: " . number_format($securityResults['retained']));
        }

        // Login attempts results
        if (isset($results['login_attempts'])) {
            $loginResults = $results['login_attempts'];
            $this->line("Login Attempts:");
            $this->line("  - Processed: " . number_format($loginResults['total_processed']));
            $this->line("  - Deleted: " . number_format($loginResults['deleted']));
            $this->line("  - Retained: " . number_format($loginResults['retained']));
        }

        // Archive results
        if (isset($results['archives_created'])) {
            $this->line("Archives:");
            $this->line("  - Created: " . number_format($results['archives_created']));
            $this->line("  - Storage Freed (MB): " . number_format($results['storage_freed_mb'], 2));
        }

        $this->line("Processed at: " . $results['processed_at']);
    }
}