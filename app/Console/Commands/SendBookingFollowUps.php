<?php

namespace App\Console\Commands;

use App\Services\EmailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendBookingFollowUps extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'bookings:send-follow-ups
                            {--hours=24 : Hours after completion to send follow-ups}
                            {--limit=50 : Maximum number of follow-ups to send}
                            {--tenant= : Specific tenant ID to process}';

    /**
     * The console command description.
     */
    protected $description = 'Send booking follow-up emails to customers after completed appointments';

    protected EmailService $emailService;

    /**
     * Create a new command instance.
     */
    public function __construct(EmailService $emailService)
    {
        parent::__construct();
        $this->emailService = $emailService;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $hoursAfter = (int) $this->option('hours');
        $limit = (int) $this->option('limit');
        $tenantId = $this->option('tenant');

        $this->info("Sending booking follow-ups ({$hoursAfter} hours after completion, limit: {$limit})");

        if ($tenantId) {
            $this->processSpecificTenant($tenantId, $hoursAfter, $limit);
        } else {
            $this->processAllTenants($hoursAfter, $limit);
        }

        return Command::SUCCESS;
    }

    /**
     * Process a specific tenant
     */
    protected function processSpecificTenant(string $tenantId, int $hoursAfter, int $limit): void
    {
        try {
            tenancy()->initializeTenancy($tenantId);

            $this->info("Processing tenant: {$tenantId}");

            $results = $this->emailService->sendBatchFollowUps($hoursAfter, $limit);

            $this->info("Tenant {$tenantId}: Sent {$results['sent']}, Failed {$results['failed']}, Skipped {$results['skipped']}");

            Log::info('Booking follow-ups processed for tenant', [
                'tenant_id' => $tenantId,
                'hours_after' => $hoursAfter,
                'results' => $results
            ]);

        } catch (\Exception $e) {
            $this->error("Failed to process tenant {$tenantId}: " . $e->getMessage());
            Log::error('Failed to process tenant for follow-ups', [
                'tenant_id' => $tenantId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Process all tenants
     */
    protected function processAllTenants(int $hoursAfter, int $limit): void
    {
        // Get all active tenants
        $tenants = \App\Models\Tenant::where('status', 'active')->get();

        $this->info("Processing {$tenants->count()} tenants");

        $totalResults = [
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0
        ];

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initializeTenancy($tenant->id);

                $this->line("Processing tenant: {$tenant->name} ({$tenant->id})");

                $results = $this->emailService->sendBatchFollowUps($hoursAfter, $limit);

                $totalResults['sent'] += $results['sent'];
                $totalResults['failed'] += $results['failed'];
                $totalResults['skipped'] += $results['skipped'];

                $this->info("  Sent {$results['sent']}, Failed {$results['failed']}, Skipped {$results['skipped']}");

                Log::info('Booking follow-ups processed for tenant', [
                    'tenant_id' => $tenant->id,
                    'tenant_name' => $tenant->name,
                    'hours_after' => $hoursAfter,
                    'results' => $results
                ]);

            } catch (\Exception $e) {
                $this->error("Failed to process tenant {$tenant->id}: " . $e->getMessage());
                Log::error('Failed to process tenant for follow-ups', [
                    'tenant_id' => $tenant->id,
                    'tenant_name' => $tenant->name,
                    'error' => $e->getMessage()
                ]);
            }
        }

        $this->info("Total results: Sent {$totalResults['sent']}, Failed {$totalResults['failed']}, Skipped {$totalResults['skipped']}");

        Log::info('Batch booking follow-ups completed', [
            'hours_after' => $hoursAfter,
            'tenants_processed' => $tenants->count(),
            'total_results' => $totalResults
        ]);
    }
}