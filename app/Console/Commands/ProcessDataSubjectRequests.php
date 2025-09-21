<?php

namespace App\Console\Commands;

use App\Models\Tenant\DataSubjectRequest;
use App\Services\GdprService;
use App\Services\DataExportService;
use App\Services\ErasureService;
use App\Jobs\ProcessDataSubjectRequest;
use App\Mail\DataSubjectRequestOverdue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ProcessDataSubjectRequests extends Command
{
    protected $signature = 'gdpr:process-requests
                            {--check-overdue : Check for overdue requests and send notifications}
                            {--auto-process : Automatically process eligible requests}
                            {--request-id= : Process specific request by UUID}';
    
    protected $description = 'Process pending GDPR data subject requests';
    
    protected GdprService $gdprService;
    protected DataExportService $exportService;
    protected ErasureService $erasureService;
    
    public function __construct(
        GdprService $gdprService,
        DataExportService $exportService,
        ErasureService $erasureService
    ) {
        parent::__construct();
        $this->gdprService = $gdprService;
        $this->exportService = $exportService;
        $this->erasureService = $erasureService;
    }
    
    public function handle(): int
    {
        $this->info('Processing GDPR data subject requests...');
        
        try {
            if ($this->option('request-id')) {
                return $this->processSpecificRequest($this->option('request-id'));
            }
            
            if ($this->option('check-overdue')) {
                $this->checkOverdueRequests();
            }
            
            if ($this->option('auto-process')) {
                $this->autoProcessRequests();
            } else {
                $this->showPendingRequests();
            }
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error('Failed to process data subject requests: ' . $e->getMessage());
            Log::error('Data subject request processing failed', ['error' => $e->getMessage()]);
            
            return Command::FAILURE;
        }
    }
    
    /**
     * Process a specific request by UUID
     */
    protected function processSpecificRequest(string $requestUuid): int
    {
        $request = DataSubjectRequest::where('request_uuid', $requestUuid)->first();
        
        if (!$request) {
            $this->error("Request not found: {$requestUuid}");
            return Command::FAILURE;
        }
        
        $this->info("Processing request: {$request->request_uuid}");
        $this->info("Type: {$request->getRequestTypeLabel()}");
        $this->info("Customer: {$request->customer->email}");
        
        if (!$this->confirm('Do you want to process this request?')) {
            return Command::SUCCESS;
        }
        
        try {
            ProcessDataSubjectRequest::dispatchSync($request);
            $this->info('Request processed successfully');
        } catch (\Exception $e) {
            $this->error('Failed to process request: ' . $e->getMessage());
            return Command::FAILURE;
        }
        
        return Command::SUCCESS;
    }
    
    /**
     * Check for overdue requests and send notifications
     */
    protected function checkOverdueRequests(): void
    {
        $this->info('Checking for overdue requests...');
        
        $overdueRequests = DataSubjectRequest::overdue()->get();
        
        if ($overdueRequests->isEmpty()) {
            $this->info('No overdue requests found');
            return;
        }
        
        $this->warn("Found {$overdueRequests->count()} overdue request(s)");
        
        foreach ($overdueRequests as $request) {
            $daysOverdue = now()->diffInDays($request->due_date);
            
            $this->line("  {$request->request_uuid}: {$request->getRequestTypeLabel()} - {$daysOverdue} days overdue");
            
            // Send notification email to administrators
            try {
                Mail::to(config('gdpr.admin_email'))
                    ->send(new DataSubjectRequestOverdue($request));
                    
                Log::warning('Overdue data subject request notification sent', [
                    'request_id' => $request->request_uuid,
                    'days_overdue' => $daysOverdue,
                ]);
            } catch (\Exception $e) {
                $this->error("Failed to send overdue notification for {$request->request_uuid}: {$e->getMessage()}");
            }
        }
    }
    
    /**
     * Automatically process eligible requests
     */
    protected function autoProcessRequests(): void
    {
        $this->info('Auto-processing eligible requests...');
        
        // Process simple access requests
        $accessRequests = DataSubjectRequest::pending()
            ->ofType(DataSubjectRequest::TYPE_ACCESS)
            ->where('identity_verified', 'verified')
            ->limit(10)
            ->get();
            
        foreach ($accessRequests as $request) {
            $this->info("Auto-processing access request: {$request->request_uuid}");
            
            try {
                ProcessDataSubjectRequest::dispatch($request);
            } catch (\Exception $e) {
                $this->error("Failed to process {$request->request_uuid}: {$e->getMessage()}");
            }
        }
        
        // Process simple portability requests
        $portabilityRequests = DataSubjectRequest::pending()
            ->ofType(DataSubjectRequest::TYPE_PORTABILITY)
            ->where('identity_verified', 'verified')
            ->limit(5)
            ->get();
            
        foreach ($portabilityRequests as $request) {
            $this->info("Auto-processing portability request: {$request->request_uuid}");
            
            try {
                $exportPath = $this->exportService->exportCustomerData(
                    $request->customer,
                    $request->request_details['format'] ?? 'json'
                );
                
                $request->complete(null, $exportPath);
                
                $this->info("Portability request completed: {$request->request_uuid}");
                
            } catch (\Exception $e) {
                $this->error("Failed to process {$request->request_uuid}: {$e->getMessage()}");
            }
        }
        
        $this->info('Auto-processing completed');
    }
    
    /**
     * Show summary of pending requests
     */
    protected function showPendingRequests(): void
    {
        $this->info('\nPending Data Subject Requests Summary:');
        $this->info('======================================');
        
        $pendingRequests = DataSubjectRequest::pending()->get();
        
        if ($pendingRequests->isEmpty()) {
            $this->info('No pending requests');
            return;
        }
        
        $requestsByType = $pendingRequests->groupBy('request_type');
        
        foreach ($requestsByType as $type => $requests) {
            $this->info("\n{$type}: {$requests->count()} request(s)");
            
            foreach ($requests as $request) {
                $daysOld = now()->diffInDays($request->created_at);
                $daysUntilDue = $request->due_date->diffInDays(now());
                
                $status = $request->identity_verified === 'verified' ? '✓' : '?';
                
                $this->line("  {$status} {$request->request_uuid} - {$request->customer->email} ({$daysOld}d old, {$daysUntilDue}d until due)");
            }
        }
        
        // Show overdue requests
        $overdueRequests = DataSubjectRequest::overdue()->get();
        
        if (!$overdueRequests->isEmpty()) {
            $this->warn("\nOverdue Requests: {$overdueRequests->count()}");
            
            foreach ($overdueRequests as $request) {
                $daysOverdue = now()->diffInDays($request->due_date);
                $this->line("  ⚠️  {$request->request_uuid} - {$request->getRequestTypeLabel()} ({$daysOverdue}d overdue)");
            }
        }
        
        // Show requests due soon
        $dueSoonRequests = DataSubjectRequest::dueSoon(7)->get();
        
        if (!$dueSoonRequests->isEmpty()) {
            $this->info("\nDue Soon (next 7 days): {$dueSoonRequests->count()}");
            
            foreach ($dueSoonRequests as $request) {
                $daysUntilDue = $request->due_date->diffInDays(now());
                $this->line("  ⏰ {$request->request_uuid} - {$request->getRequestTypeLabel()} ({$daysUntilDue}d until due)");
            }
        }
        
        $this->info("\nUse --auto-process to automatically process eligible requests");
        $this->info("Use --check-overdue to check for and notify about overdue requests");
    }
}