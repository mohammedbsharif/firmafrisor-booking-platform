<?php

namespace App\Console\Commands;

use App\Models\Tenant\ActionToken;
use App\Models\Tenant\Booking;
use App\Services\TokenService;
use Illuminate\Console\Command;

class TokenManagement extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tokens:manage
                          {action : Action to perform (cleanup|stats|health|regenerate)}
                          {--tenant=* : Specific tenant(s) to process}
                          {--days=30 : Days for cleanup operations}
                          {--booking= : Specific booking ID for regenerate}
                          {--dry-run : Show what would be done without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Manage booking action tokens - cleanup, stats, health checks, and regeneration';

    protected TokenService $tokenService;

    /**
     * Create a new command instance.
     */
    public function __construct(TokenService $tokenService)
    {
        parent::__construct();
        $this->tokenService = $tokenService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $action = $this->argument('action');

        switch ($action) {
            case 'cleanup':
                return $this->handleCleanup();
            case 'stats':
                return $this->handleStats();
            case 'health':
                return $this->handleHealth();
            case 'regenerate':
                return $this->handleRegenerate();
            default:
                $this->error("Unknown action: {$action}");
                $this->info("Available actions: cleanup, stats, health, regenerate");
                return 1;
        }
    }

    /**
     * Handle token cleanup
     */
    protected function handleCleanup(): int
    {
        $days = (int) $this->option('days');
        $dryRun = $this->option('dry-run');

        $this->info("Token cleanup" . ($dryRun ? ' (DRY RUN)' : '') . " - Removing tokens older than {$days} days");

        $totalCleaned = 0;

        $this->processTenantsWithProgress(function ($tenant) use ($days, $dryRun, &$totalCleaned) {
            $this->line("Processing tenant: {$tenant->name}");

            if ($dryRun) {
                $count = ActionToken::needsCleanup($days)->count();
                $this->info("  Would clean up {$count} tokens");
            } else {
                $count = $this->tokenService->cleanupExpiredTokens($days);
                $this->info("  Cleaned up {$count} tokens");
            }

            $totalCleaned += $count;
        });

        $this->info("Total tokens " . ($dryRun ? 'would be ' : '') . "cleaned: {$totalCleaned}");

        return 0;
    }

    /**
     * Handle token statistics
     */
    protected function handleStats(): int
    {
        $this->info("Token Statistics Report");
        $this->line(str_repeat('=', 50));

        $allStats = [];

        $this->processTenantsWithProgress(function ($tenant) use (&$allStats) {
            $this->line("Tenant: {$tenant->name}");

            $stats = $this->tokenService->getTokenStats(30);
            $allStats[] = $stats;

            $this->table(
                ['Metric', 'Value'],
                [
                    ['Total Created (30 days)', $stats['total_created']],
                    ['Total Used (30 days)', $stats['total_used']],
                    ['Usage Rate', $stats['usage_rate'] . '%'],
                    ['Expired Unused', $stats['expired_unused']],
                ]
            );

            if (!empty($stats['by_type'])) {
                $this->line("By Type:");
                foreach ($stats['by_type'] as $type => $count) {
                    $this->line("  {$type}: {$count}");
                }
            }

            $this->line('');
        });

        // Aggregate statistics
        if (count($allStats) > 1) {
            $this->line("Aggregate Statistics:");
            $totalCreated = array_sum(array_column($allStats, 'total_created'));
            $totalUsed = array_sum(array_column($allStats, 'total_used'));
            $avgUsageRate = $totalCreated > 0 ? round(($totalUsed / $totalCreated) * 100, 2) : 0;

            $this->table(
                ['Metric', 'Value'],
                [
                    ['Total Created (All Tenants)', $totalCreated],
                    ['Total Used (All Tenants)', $totalUsed],
                    ['Average Usage Rate', $avgUsageRate . '%'],
                ]
            );
        }

        return 0;
    }

    /**
     * Handle security health check
     */
    protected function handleHealth(): int
    {
        $this->info("Token Security Health Check");
        $this->line(str_repeat('=', 50));

        $hasIssues = false;

        $this->processTenantsWithProgress(function ($tenant) use (&$hasIssues) {
            $this->line("Tenant: {$tenant->name}");

            $health = $this->tokenService->checkTokenSecurity();

            if ($health['healthy']) {
                $this->info("  ✓ No security issues detected");
            } else {
                $this->warn("  ⚠ Security issues detected:");
                foreach ($health['issues'] as $issue) {
                    $this->warn("    - {$issue}");
                }
                $hasIssues = true;
            }

            $this->line("  Security Events (7 days): {$health['security_events']}");
            $this->line('');
        });

        if ($hasIssues) {
            $this->error("Security issues found! Please review the reports above.");
            return 1;
        }

        $this->info("All tenants passed security health check.");
        return 0;
    }

    /**
     * Handle token regeneration
     */
    protected function handleRegenerate(): int
    {
        $bookingId = $this->option('booking');
        $dryRun = $this->option('dry-run');

        if (!$bookingId) {
            $this->error("Booking ID is required for regenerate action. Use --booking=ID");
            return 1;
        }

        $this->info("Token regeneration" . ($dryRun ? ' (DRY RUN)' : '') . " for booking {$bookingId}");

        $processed = false;

        $this->processTenantsWithProgress(function ($tenant) use ($bookingId, $dryRun, &$processed) {
            $booking = Booking::find($bookingId);

            if (!$booking) {
                return; // Continue to next tenant
            }

            $this->line("Found booking {$booking->booking_number} in tenant: {$tenant->name}");
            $processed = true;

            if ($dryRun) {
                $this->info("  Would regenerate tokens for this booking");
                $activeTokens = $booking->actionTokens()->where('is_active', true)->count();
                $this->info("  Current active tokens: {$activeTokens}");
            } else {
                $oldTokens = $booking->actionTokens()->where('is_active', true)->count();
                $newTokens = $this->tokenService->regenerateTokens($booking);

                $this->info("  Invalidated {$oldTokens} old tokens");
                $this->info("  Generated " . count($newTokens) . " new tokens");

                foreach ($newTokens as $type => $token) {
                    $this->line("    {$type}: " . substr($token->token, 0, 8) . "...");
                }
            }
        });

        if (!$processed) {
            $this->error("Booking {$bookingId} not found in any tenant database");
            return 1;
        }

        return 0;
    }

    /**
     * Process tenants with progress bar
     */
    protected function processTenantsWithProgress(callable $callback): void
    {
        $tenants = $this->getTenants();

        if ($tenants->isEmpty()) {
            $this->warn("No tenants found");
            return;
        }

        $progressBar = $this->output->createProgressBar($tenants->count());
        $progressBar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');

        foreach ($tenants as $tenant) {
            $progressBar->setMessage("Processing: {$tenant->name}");
            $progressBar->advance();

            tenancy()->initialize($tenant);
            $callback($tenant);
            tenancy()->end();
        }

        $progressBar->finish();
        $this->line('');
    }

    /**
     * Get tenants to process
     */
    protected function getTenants()
    {
        $tenantIds = $this->option('tenant');

        if (!empty($tenantIds)) {
            return \App\Models\Tenant::whereIn('id', $tenantIds)->get();
        }

        return \App\Models\Tenant::all();
    }
}