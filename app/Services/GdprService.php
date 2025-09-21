<?php

namespace App\Services;

use App\Models\Tenant\Customer;
use App\Models\Tenant\ConsentRecord;
use App\Models\Tenant\DataSubjectRequest;
use App\Models\Tenant\PrivacySettings;
use App\Jobs\ProcessDataSubjectRequest;
use App\Jobs\SendDataExportEmail;
use App\Jobs\NotifyDataBreach;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class GdprService
{
    protected ConsentService $consentService;
    protected DataRetentionService $retentionService;
    protected DataExportService $exportService;
    protected ErasureService $erasureService;
    
    public function __construct(
        ConsentService $consentService,
        DataRetentionService $retentionService,
        DataExportService $exportService,
        ErasureService $erasureService
    ) {
        $this->consentService = $consentService;
        $this->retentionService = $retentionService;
        $this->exportService = $exportService;
        $this->erasureService = $erasureService;
    }
    
    /**
     * Process data subject access request (Article 15 GDPR)
     */
    public function processAccessRequest(int $customerId, array $requestDetails = []): DataSubjectRequest
    {
        $customer = Customer::findOrFail($customerId);
        
        // Create the request record
        $request = DataSubjectRequest::createRequest(
            $customerId,
            DataSubjectRequest::TYPE_ACCESS,
            'Customer data access request',
            $requestDetails,
            request()->ip(),
            request()->userAgent()
        );
        
        // Process immediately for simple requests
        ProcessDataSubjectRequest::dispatch($request);
        
        Log::info('Data subject access request created', [
            'customer_id' => $customerId,
            'request_id' => $request->id,
            'request_uuid' => $request->request_uuid,
        ]);
        
        return $request;
    }
    
    /**
     * Process data portability request (Article 20 GDPR)
     */
    public function processPortabilityRequest(int $customerId, array $requestDetails = []): DataSubjectRequest
    {
        $customer = Customer::findOrFail($customerId);
        
        $request = DataSubjectRequest::createRequest(
            $customerId,
            DataSubjectRequest::TYPE_PORTABILITY,
            'Customer data portability request',
            $requestDetails,
            request()->ip(),
            request()->userAgent()
        );
        
        // Generate and send data export
        $exportPath = $this->exportService->exportCustomerData($customer);
        
        $request->complete(null, $exportPath);
        
        // Send email with download link
        SendDataExportEmail::dispatch($customer, $exportPath);
        
        Log::info('Data portability request processed', [
            'customer_id' => $customerId,
            'request_id' => $request->id,
            'export_path' => $exportPath,
        ]);
        
        return $request;
    }
    
    /**
     * Process erasure request (Article 17 GDPR - Right to be Forgotten)
     */
    public function processErasureRequest(int $customerId, string $reason = null): DataSubjectRequest
    {
        $customer = Customer::findOrFail($customerId);
        
        $request = DataSubjectRequest::createRequest(
            $customerId,
            DataSubjectRequest::TYPE_ERASURE,
            'Customer data erasure request - Right to be Forgotten',
            ['reason' => $reason],
            request()->ip(),
            request()->userAgent()
        );
        
        // Check if erasure is possible (no legal obligations)
        if ($this->canEraseCustomerData($customer)) {
            $this->erasureService->processErasure($customer);
            $request->complete(['erasure_completed' => true]);
            
            Log::info('Customer data erasure completed', [
                'customer_id' => $customerId,
                'request_id' => $request->id,
            ]);
        } else {
            $request->reject('Cannot erase data due to legal obligations (accounting, contracts)');
            
            Log::info('Customer data erasure rejected', [
                'customer_id' => $customerId,
                'request_id' => $request->id,
                'reason' => 'Legal obligations prevent erasure',
            ]);
        }
        
        return $request;
    }
    
    /**
     * Process rectification request (Article 16 GDPR)
     */
    public function processRectificationRequest(
        int $customerId, 
        array $corrections, 
        string $reason = null
    ): DataSubjectRequest {
        $customer = Customer::findOrFail($customerId);
        
        $request = DataSubjectRequest::createRequest(
            $customerId,
            DataSubjectRequest::TYPE_RECTIFICATION,
            'Customer data rectification request',
            ['corrections' => $corrections, 'reason' => $reason],
            request()->ip(),
            request()->userAgent()
        );
        
        // Apply corrections
        $allowedFields = ['first_name', 'last_name', 'email', 'phone', 'date_of_birth'];
        $updates = array_intersect_key($corrections, array_flip($allowedFields));
        
        if (!empty($updates)) {
            $oldValues = $customer->only(array_keys($updates));
            $customer->update($updates);
            
            $request->complete([
                'old_values' => $oldValues,
                'new_values' => $updates,
                'corrected_fields' => array_keys($updates),
            ]);
            
            Log::info('Customer data rectification completed', [
                'customer_id' => $customerId,
                'request_id' => $request->id,
                'corrected_fields' => array_keys($updates),
            ]);
        } else {
            $request->reject('No valid fields provided for correction');
        }
        
        return $request;
    }
    
    /**
     * Update customer consent preferences
     */
    public function updateConsentPreferences(
        int $customerId, 
        array $consents, 
        string $ip = null, 
        string $userAgent = null
    ): array {
        $customer = Customer::findOrFail($customerId);
        $results = [];
        
        foreach ($consents as $consentType => $granted) {
            if ($granted) {
                $consent = $this->consentService->grantConsent(
                    $customerId,
                    $consentType,
                    ConsentRecord::BASIS_CONSENT,
                    $ip,
                    $userAgent
                );
                $results[$consentType] = 'granted';
            } else {
                $this->consentService->withdrawConsent($customerId, $consentType);
                $results[$consentType] = 'withdrawn';
            }
        }
        
        // Update privacy settings
        $privacySettings = PrivacySettings::firstOrCreate(['customer_id' => $customerId]);
        $privacyUpdates = [];
        
        if (isset($consents['marketing_email'])) {
            $privacyUpdates['allow_email_marketing'] = $consents['marketing_email'];
        }
        if (isset($consents['marketing_sms'])) {
            $privacyUpdates['allow_sms_marketing'] = $consents['marketing_sms'];
        }
        if (isset($consents['analytics'])) {
            $privacyUpdates['allow_analytics'] = $consents['analytics'];
        }
        
        if (!empty($privacyUpdates)) {
            $privacySettings->update($privacyUpdates);
        }
        
        Log::info('Customer consent preferences updated', [
            'customer_id' => $customerId,
            'consents' => $results,
        ]);
        
        return $results;
    }
    
    /**
     * Get customer's GDPR compliance status
     */
    public function getCustomerComplianceStatus(int $customerId): array
    {
        $customer = Customer::findOrFail($customerId);
        $consents = ConsentRecord::getCustomerConsentSummary($customerId);
        $privacySettings = PrivacySettings::where('customer_id', $customerId)->first();
        $dataRequests = DataSubjectRequest::where('customer_id', $customerId)
                                           ->orderBy('created_at', 'desc')
                                           ->limit(10)
                                           ->get();
        
        return [
            'customer' => [
                'id' => $customer->id,
                'email' => $customer->email,
                'has_gdpr_consent' => $customer->hasGdprConsent(),
                'gdpr_consent_at' => $customer->gdpr_consent_at,
                'is_anonymized' => $customer->isAnonymized(),
            ],
            'consents' => $consents,
            'privacy_settings' => $privacySettings?->toArray(),
            'data_requests' => $dataRequests->map(function ($request) {
                return [
                    'id' => $request->id,
                    'uuid' => $request->request_uuid,
                    'type' => $request->request_type,
                    'status' => $request->status,
                    'created_at' => $request->created_at,
                    'completed_at' => $request->completed_at,
                ];
            }),
            'retention_status' => [
                'eligible_for_deletion' => $customer->isEligibleForDeletion(),
                'retention_period' => $customer->getRetentionPeriod(),
                'days_until_deletion' => $this->retentionService->getDaysUntilDeletion($customer),
            ],
        ];
    }
    
    /**
     * Check if customer data can be erased
     */
    protected function canEraseCustomerData(Customer $customer): bool
    {
        // Check for legal obligations that prevent erasure
        
        // 1. Recent bookings (within accounting retention period)
        $recentBookings = $customer->bookings()
            ->where('created_at', '>', now()->subYears(5)) // Danish accounting law: 5 years
            ->exists();
            
        if ($recentBookings) {
            return false;
        }
        
        // 2. Outstanding payments or refunds
        // This would be implemented when payment system is added
        
        // 3. Active legal proceedings
        // This would be checked against any legal hold system
        
        return true;
    }
    
    /**
     * Generate GDPR compliance report for tenant
     */
    public function generateComplianceReport(Carbon $from, Carbon $to): array
    {
        return [
            'period' => [
                'from' => $from->toISOString(),
                'to' => $to->toISOString(),
            ],
            'customers' => [
                'total' => Customer::whereBetween('created_at', [$from, $to])->count(),
                'with_consent' => Customer::whereNotNull('gdpr_consent_at')
                                         ->whereBetween('created_at', [$from, $to])
                                         ->count(),
                'anonymized' => Customer::anonymized()
                                       ->whereBetween('gdpr_anonymized_at', [$from, $to])
                                       ->count(),
            ],
            'data_requests' => [
                'total' => DataSubjectRequest::whereBetween('created_at', [$from, $to])->count(),
                'by_type' => DataSubjectRequest::whereBetween('created_at', [$from, $to])
                                              ->groupBy('request_type')
                                              ->selectRaw('request_type, count(*) as count')
                                              ->pluck('count', 'request_type'),
                'by_status' => DataSubjectRequest::whereBetween('created_at', [$from, $to])
                                                ->groupBy('status')
                                                ->selectRaw('status, count(*) as count')
                                                ->pluck('count', 'status'),
                'overdue' => DataSubjectRequest::overdue()->count(),
            ],
            'consents' => [
                'granted' => ConsentRecord::active()
                                         ->whereBetween('granted_at', [$from, $to])
                                         ->count(),
                'withdrawn' => ConsentRecord::withdrawn()
                                           ->whereBetween('withdrawn_at', [$from, $to])
                                           ->count(),
                'by_type' => ConsentRecord::whereBetween('created_at', [$from, $to])
                                         ->groupBy('consent_type')
                                         ->selectRaw('consent_type, count(*) as count')
                                         ->pluck('count', 'consent_type'),
            ],
            'retention' => [
                'eligible_for_deletion' => Customer::eligibleForPermanentDeletion()->count(),
                'scheduled_deletions' => $this->retentionService->getScheduledDeletions(),
            ],
        ];
    }
}