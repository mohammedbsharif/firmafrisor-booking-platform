<?php

namespace App\Jobs;

use App\Models\Tenant\DataSubjectRequest;
use App\Services\DataExportService;
use App\Services\ErasureService;
use App\Mail\DataSubjectRequestCompleted;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ProcessDataSubjectRequest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    
    protected DataSubjectRequest $request;
    
    public $timeout = 300; // 5 minutes
    public $tries = 3;
    
    public function __construct(DataSubjectRequest $request)
    {
        $this->request = $request;
    }
    
    public function handle(
        DataExportService $exportService,
        ErasureService $erasureService
    ): void {
        Log::info('Processing data subject request', [
            'request_id' => $this->request->request_uuid,
            'type' => $this->request->request_type,
            'customer_id' => $this->request->customer_id,
        ]);
        
        try {
            // Mark as in progress
            $this->request->update(['status' => DataSubjectRequest::STATUS_IN_PROGRESS]);
            
            $responseData = null;
            $exportFilePath = null;
            
            switch ($this->request->request_type) {
                case DataSubjectRequest::TYPE_ACCESS:
                    $responseData = $this->processAccessRequest();
                    break;
                    
                case DataSubjectRequest::TYPE_PORTABILITY:
                    $exportFilePath = $this->processPortabilityRequest($exportService);
                    break;
                    
                case DataSubjectRequest::TYPE_ERASURE:
                    $responseData = $this->processErasureRequest($erasureService);
                    break;
                    
                case DataSubjectRequest::TYPE_RECTIFICATION:
                    $responseData = $this->processRectificationRequest();
                    break;
                    
                case DataSubjectRequest::TYPE_RESTRICT:
                    $responseData = $this->processRestrictionRequest();
                    break;
                    
                case DataSubjectRequest::TYPE_OBJECT:
                    $responseData = $this->processObjectionRequest();
                    break;
                    
                default:
                    throw new \Exception("Unsupported request type: {$this->request->request_type}");
            }
            
            // Mark as completed
            $this->request->complete($responseData, $exportFilePath);
            
            // Send completion notification
            $this->sendCompletionNotification();
            
            Log::info('Data subject request processed successfully', [
                'request_id' => $this->request->request_uuid,
                'type' => $this->request->request_type,
            ]);
            
        } catch (\Exception $e) {
            $this->request->addNote("Processing failed: {$e->getMessage()}");
            
            Log::error('Data subject request processing failed', [
                'request_id' => $this->request->request_uuid,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            throw $e;
        }
    }
    
    /**
     * Process data access request
     */
    protected function processAccessRequest(): array
    {
        $customer = $this->request->customer;
        
        return [
            'request_type' => 'data_access',
            'customer_data' => [
                'personal_information' => [
                    'first_name' => $customer->first_name,
                    'last_name' => $customer->last_name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'gender' => $customer->gender,
                    'date_of_birth' => $customer->date_of_birth?->toDateString(),
                    'preferred_language' => $customer->preferred_language,
                ],
                'account_information' => [
                    'status' => $customer->status,
                    'is_vip' => $customer->is_vip,
                    'loyalty_points' => $customer->loyalty_points,
                    'total_spent' => $customer->total_spent,
                    'total_visits' => $customer->total_visits,
                    'created_at' => $customer->created_at->toISOString(),
                    'last_visit_at' => $customer->last_visit_at?->toISOString(),
                ],
                'communication_preferences' => [
                    'email_notifications' => $customer->email_notifications,
                    'sms_notifications' => $customer->sms_notifications,
                    'marketing_emails' => $customer->marketing_emails,
                    'marketing_sms' => $customer->marketing_sms,
                ],
                'gdpr_information' => [
                    'consent_given_at' => $customer->gdpr_consent_at?->toISOString(),
                    'consent_ip' => $customer->gdpr_consent_ip,
                    'anonymized_at' => $customer->gdpr_anonymized_at?->toISOString(),
                ],
            ],
            'data_sources' => [
                'booking_system',
                'customer_management',
                'communication_system',
            ],
            'generated_at' => now()->toISOString(),
        ];
    }
    
    /**
     * Process data portability request
     */
    protected function processPortabilityRequest(DataExportService $exportService): string
    {
        $format = $this->request->request_details['format'] ?? 'json';
        
        return $exportService->exportCustomerData(
            $this->request->customer,
            $format
        );
    }
    
    /**
     * Process erasure request
     */
    protected function processErasureRequest(ErasureService $erasureService): array
    {
        // Check if erasure is possible
        $canErase = $erasureService->canEraseCustomer($this->request->customer);
        
        if (!$canErase['can_erase']) {
            // Reject the request
            $this->request->reject(
                'Cannot erase data: ' . implode(', ', $canErase['reasons'])
            );
            
            return [
                'erasure_completed' => false,
                'reasons' => $canErase['reasons'],
                'alternative_action' => $canErase['will_anonymize_instead'] ? 'Data will be anonymized instead' : null,
            ];
        }
        
        // Proceed with erasure
        $results = $erasureService->processErasure(
            $this->request->customer,
            'GDPR data subject request: ' . $this->request->request_uuid
        );
        
        return [
            'erasure_completed' => true,
            'erasure_results' => $results,
        ];
    }
    
    /**
     * Process rectification request
     */
    protected function processRectificationRequest(): array
    {
        $corrections = $this->request->request_details['corrections'] ?? [];
        $customer = $this->request->customer;
        
        if (empty($corrections)) {
            throw new \Exception('No corrections specified in request');
        }
        
        $allowedFields = ['first_name', 'last_name', 'email', 'phone', 'date_of_birth'];
        $updates = array_intersect_key($corrections, array_flip($allowedFields));
        
        if (empty($updates)) {
            throw new \Exception('No valid fields provided for correction');
        }
        
        $oldValues = $customer->only(array_keys($updates));
        $customer->update($updates);
        
        return [
            'rectification_completed' => true,
            'corrected_fields' => array_keys($updates),
            'old_values' => $oldValues,
            'new_values' => $updates,
        ];
    }
    
    /**
     * Process restriction request
     */
    protected function processRestrictionRequest(): array
    {
        // This would implement processing restriction
        // For now, we'll mark it as requiring manual review
        
        $this->request->addNote('Restriction request requires manual review by compliance team');
        
        return [
            'restriction_applied' => false,
            'requires_manual_review' => true,
            'next_steps' => 'Request forwarded to compliance team for manual processing',
        ];
    }
    
    /**
     * Process objection request
     */
    protected function processObjectionRequest(): array
    {
        $objectionType = $this->request->request_details['objection_type'] ?? 'general';
        $customer = $this->request->customer;
        
        $results = ['objection_processed' => true];
        
        switch ($objectionType) {
            case 'marketing':
                // Stop all marketing communications
                $customer->update([
                    'marketing_emails' => false,
                    'marketing_sms' => false,
                ]);
                
                // Withdraw marketing consents
                app(\App\Services\ConsentService::class)->withdrawConsent(
                    $customer->id,
                    'marketing_email',
                    'Customer objection'
                );
                app(\App\Services\ConsentService::class)->withdrawConsent(
                    $customer->id,
                    'marketing_sms',
                    'Customer objection'
                );
                
                $results['marketing_stopped'] = true;
                break;
                
            case 'profiling':
                // Stop automated decision making and profiling
                $customer->update(['allow_profiling' => false]);
                $results['profiling_stopped'] = true;
                break;
                
            default:
                $results['requires_manual_review'] = true;
                $this->request->addNote('General objection requires manual review by compliance team');
        }
        
        return $results;
    }
    
    /**
     * Send completion notification to customer
     */
    protected function sendCompletionNotification(): void
    {
        try {
            Mail::to($this->request->customer->email)
                ->send(new DataSubjectRequestCompleted($this->request));
        } catch (\Exception $e) {
            Log::warning('Failed to send data subject request completion notification', [
                'request_id' => $this->request->request_uuid,
                'error' => $e->getMessage(),
            ]);
        }
    }
    
    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Data subject request job failed', [
            'request_id' => $this->request->request_uuid,
            'error' => $exception->getMessage(),
        ]);
        
        $this->request->addNote("Processing failed after {$this->tries} attempts: {$exception->getMessage()}");
        
        // Notify compliance team of failure
        try {
            Mail::to(config('gdpr.admin_email'))
                ->send(new \App\Mail\DataSubjectRequestFailed($this->request, $exception));
        } catch (\Exception $e) {
            Log::error('Failed to send failure notification', ['error' => $e->getMessage()]);
        }
    }
}