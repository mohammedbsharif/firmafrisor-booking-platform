<?php

namespace App\Console\Commands;

use App\Services\DataRetentionService;
use App\Services\ConsentService;
use App\Services\DataExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EnforceDataRetention extends Command
{
    protected $signature = 'gdpr:enforce-retention 
                            {--dry-run : Show what would be deleted without actually deleting}
                            {--type=all : Type of retention to enforce (all, customers, bookings, communications, consents, audit, sessions)}';
    
    protected $description = 'Enforce GDPR data retention policies by cleaning up old data';
    
    protected DataRetentionService $retentionService;
    protected ConsentService $consentService;
    protected DataExportService $exportService;
    
    public function __construct(
        DataRetentionService $retentionService,
        ConsentService $consentService,
        DataExportService $exportService
    ) {
        parent::__construct();
        $this->retentionService = $retentionService;
        $this->consentService = $consentService;
        $this->exportService = $exportService;
    }
    
    public function handle(): int
    {
        $this->info('Starting GDPR data retention enforcement...');
        
        $isDryRun = $this->option('dry-run');
        $type = $this->option('type');
        
        if ($isDryRun) {
            $this->warn('DRY RUN MODE - No data will actually be deleted');
        }
        
        try {
            // Expire old consents first
            $this->expireOldConsents();
            
            // Clean up old export files
            $this->cleanupOldExports();
            
            if (!$isDryRun) {
                // Enforce data retention policies
                $results = $this->retentionService->processDataRetention();
                $this->displayResults($results);
            } else {
                // Show what would be deleted
                $this->showDryRunResults();
            }
            
            $this->info('Data retention enforcement completed successfully.');
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error('Data retention enforcement failed: ' . $e->getMessage());
            Log::error('Data retention command failed', ['error' => $e->getMessage()]);
            
            return Command::FAILURE;
        }
    }
    
    /**
     * Expire old consents
     */
    protected function expireOldConsents(): void
    {
        $this->info('Checking for expired consents...');
        
        $expiredCount = $this->consentService->expireOldConsents();
        
        if ($expiredCount > 0) {
            $this->info("Expired {$expiredCount} old consent(s)");
        } else {
            $this->info('No expired consents found');
        }
    }
    
    /**
     * Clean up old export files
     */
    protected function cleanupOldExports(): void
    {
        $this->info('Cleaning up old export files...');
        
        $deletedCount = $this->exportService->cleanupOldExports(30); // 30 days
        
        if ($deletedCount > 0) {
            $this->info("Deleted {$deletedCount} old export file(s)");
        } else {
            $this->info('No old export files found');
        }
    }
    
    /**
     * Display retention results
     */
    protected function displayResults(array $results): void
    {
        $this->info('\nData Retention Results:');
        $this->info('========================');
        
        foreach ($results as $category => $categoryResults) {
            $this->info("\n{$category}:");
            
            if (is_array($categoryResults)) {
                foreach ($categoryResults as $key => $value) {
                    $this->line("  {$key}: {$value}");
                }
            } else {
                $this->line("  {$categoryResults}");
            }
        }
        
        // Calculate totals
        $totalCustomersAnonymized = $results['customers']['anonymized'] ?? 0;
        $totalCustomersDeleted = $results['customers']['deleted'] ?? 0;
        $totalRecordsProcessed = collect($results)->flatten()->sum();
        
        $this->info("\nSummary:");
        $this->info("  Customers anonymized: {$totalCustomersAnonymized}");
        $this->info("  Customers deleted: {$totalCustomersDeleted}");
        $this->info("  Total records processed: {$totalRecordsProcessed}");
    }
    
    /**
     * Show dry run results
     */
    protected function showDryRunResults(): void
    {
        $this->info('\nDRY RUN - What would be processed:');
        $this->info('=====================================');
        
        $scheduledDeletions = $this->retentionService->getScheduledDeletions();
        
        $this->info("\nCustomers eligible for anonymization:");
        foreach ($scheduledDeletions['customers_for_anonymization'] as $customer) {
            $this->line("  ID: {$customer['id']}, Email: {$customer['email']}, Inactive for: {$customer['days_inactive']} days");
        }
        
        $this->info("\nCustomers eligible for deletion:");
        foreach ($scheduledDeletions['customers_for_deletion'] as $customer) {
            $this->line("  ID: {$customer['id']}, Anonymized: {$customer['days_since_anonymization']} days ago");
        }
        
        $retentionSummary = $this->retentionService->getRetentionSummary();
        
        $this->info("\nRetention Summary:");
        $this->line("  Total customers: {$retentionSummary['stats']['total_customers']}");
        $this->line("  Active customers: {$retentionSummary['stats']['active_customers']}");
        $this->line("  Anonymized customers: {$retentionSummary['stats']['anonymized_customers']}");
        $this->line("  Eligible for anonymization: {$retentionSummary['stats']['customers_eligible_for_anonymization']}");
        $this->line("  Eligible for deletion: {$retentionSummary['stats']['customers_eligible_for_deletion']}");
    }
}