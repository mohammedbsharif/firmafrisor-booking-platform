<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\GdprService;
use App\Services\ConsentService;
use App\Models\Tenant\Customer;
use App\Models\Tenant\PrivacySettings;
use App\Models\Tenant\DataSubjectRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PrivacyController extends Controller
{
    protected GdprService $gdprService;
    protected ConsentService $consentService;
    
    public function __construct(GdprService $gdprService, ConsentService $consentService)
    {
        $this->gdprService = $gdprService;
        $this->consentService = $consentService;
    }
    
    /**
     * Show customer privacy dashboard
     */
    public function dashboard(Request $request)
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $complianceStatus = $this->gdprService->getCustomerComplianceStatus($customer->id);
        
        return response()->json([
            'customer' => $customer,
            'compliance_status' => $complianceStatus,
            'privacy_rights' => $this->getPrivacyRights(),
        ]);
    }
    
    /**
     * Get customer privacy settings
     */
    public function getPrivacySettings(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $privacySettings = PrivacySettings::firstOrCreate(['customer_id' => $customer->id]);
        $consents = $this->consentService->getActiveConsents($customer->id);
        $marketingStatus = $this->consentService->getMarketingConsentStatus($customer->id);
        
        return response()->json([
            'privacy_settings' => $privacySettings,
            'consents' => $consents,
            'marketing_status' => $marketingStatus,
        ]);
    }
    
    /**
     * Update privacy settings
     */
    public function updatePrivacySettings(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'allow_email_marketing' => 'boolean',
            'allow_sms_marketing' => 'boolean',
            'allow_phone_marketing' => 'boolean',
            'allow_postal_marketing' => 'boolean',
            'allow_analytics' => 'boolean',
            'allow_personalization' => 'boolean',
            'allow_third_party_sharing' => 'boolean',
            'allow_automated_decisions' => 'boolean',
            'data_retention_preference' => 'in:minimum,standard,extended',
            'email_frequency' => 'in:never,weekly,monthly,quarterly',
            'sms_frequency' => 'in:never,urgent_only,monthly',
            'cookie_preferences' => 'array',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $privacySettings = PrivacySettings::firstOrCreate(['customer_id' => $customer->id]);
        $privacySettings->update($request->only([
            'allow_email_marketing',
            'allow_sms_marketing',
            'allow_phone_marketing',
            'allow_postal_marketing',
            'allow_analytics',
            'allow_personalization',
            'allow_third_party_sharing',
            'allow_automated_decisions',
            'data_retention_preference',
            'email_frequency',
            'sms_frequency',
        ]));
        
        // Update consents based on privacy settings
        $consentUpdates = [];
        if ($request->has('allow_email_marketing')) {
            $consentUpdates['marketing_email'] = $request->boolean('allow_email_marketing');
        }
        if ($request->has('allow_sms_marketing')) {
            $consentUpdates['marketing_sms'] = $request->boolean('allow_sms_marketing');
        }
        if ($request->has('allow_analytics')) {
            $consentUpdates['analytics'] = $request->boolean('allow_analytics');
        }
        
        if (!empty($consentUpdates)) {
            $this->gdprService->updateConsentPreferences(
                $customer->id,
                $consentUpdates,
                $request->ip(),
                $request->userAgent()
            );
        }
        
        // Update cookie preferences if provided
        if ($request->has('cookie_preferences')) {
            $this->consentService->processCookieConsent(
                $customer->id,
                $request->input('cookie_preferences'),
                $request->ip(),
                $request->userAgent()
            );
        }
        
        return response()->json([
            'message' => 'Privacy settings updated successfully',
            'privacy_settings' => $privacySettings->fresh(),
        ]);
    }
    
    /**
     * Request data export (Data Portability)
     */
    public function requestDataExport(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'format' => 'in:json,xml,csv',
            'email' => 'required|email',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        // Verify email matches customer
        if (strtolower($request->input('email')) !== strtolower($customer->email)) {
            return response()->json(['error' => 'Email does not match customer record'], 403);
        }
        
        $format = $request->input('format', 'json');
        
        $dataRequest = $this->gdprService->processPortabilityRequest(
            $customer->id,
            ['format' => $format]
        );
        
        return response()->json([
            'message' => 'Data export request submitted successfully',
            'request_id' => $dataRequest->request_uuid,
            'status' => $dataRequest->status,
            'estimated_completion' => now()->addHours(24)->toISOString(),
        ]);
    }
    
    /**
     * Request data correction (Rectification)
     */
    public function requestDataCorrection(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'corrections' => 'required|array',
            'corrections.first_name' => 'sometimes|string|max:255',
            'corrections.last_name' => 'sometimes|string|max:255',
            'corrections.email' => 'sometimes|email|max:255',
            'corrections.phone' => 'sometimes|string|max:20',
            'corrections.date_of_birth' => 'sometimes|date',
            'reason' => 'required|string|max:1000',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $dataRequest = $this->gdprService->processRectificationRequest(
            $customer->id,
            $request->input('corrections'),
            $request->input('reason')
        );
        
        return response()->json([
            'message' => 'Data correction request submitted successfully',
            'request_id' => $dataRequest->request_uuid,
            'status' => $dataRequest->status,
        ]);
    }
    
    /**
     * Request account deletion (Right to be Forgotten)
     */
    public function requestAccountDeletion(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000',
            'confirm_email' => 'required|email',
            'understand_consequences' => 'required|accepted',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        // Verify email matches customer
        if (strtolower($request->input('confirm_email')) !== strtolower($customer->email)) {
            return response()->json(['error' => 'Confirmation email does not match'], 403);
        }
        
        $dataRequest = $this->gdprService->processErasureRequest(
            $customer->id,
            $request->input('reason')
        );
        
        return response()->json([
            'message' => 'Account deletion request submitted successfully',
            'request_id' => $dataRequest->request_uuid,
            'status' => $dataRequest->status,
            'note' => 'If approved, your account and personal data will be permanently deleted or anonymized in accordance with legal requirements.',
        ]);
    }
    
    /**
     * Get data subject requests history
     */
    public function getDataRequests(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $requests = DataSubjectRequest::where('customer_id', $customer->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($request) {
                return [
                    'id' => $request->request_uuid,
                    'type' => $request->request_type,
                    'type_label' => $request->getRequestTypeLabel(),
                    'status' => $request->status,
                    'status_label' => $request->getStatusLabel(),
                    'description' => $request->description,
                    'created_at' => $request->created_at,
                    'completed_at' => $request->completed_at,
                    'due_date' => $request->due_date,
                    'is_overdue' => $request->isOverdue(),
                ];
            });
            
        return response()->json(['requests' => $requests]);
    }
    
    /**
     * Download data export
     */
    public function downloadExport(Request $request, string $requestId): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $dataRequest = DataSubjectRequest::where('request_uuid', $requestId)
            ->where('customer_id', $customer->id)
            ->where('request_type', DataSubjectRequest::TYPE_PORTABILITY)
            ->where('status', DataSubjectRequest::STATUS_COMPLETED)
            ->first();
            
        if (!$dataRequest) {
            return response()->json(['error' => 'Export request not found or not completed'], 404);
        }
        
        if (!$dataRequest->export_file_path) {
            return response()->json(['error' => 'Export file not available'], 404);
        }
        
        // In a real implementation, this would return a secure download URL
        // For now, return the file path that can be used to generate download
        return response()->json([
            'download_url' => route('gdpr.download-file', ['file' => basename($dataRequest->export_file_path)]),
            'expires_at' => now()->addDays(7)->toISOString(),
        ]);
    }
    
    /**
     * Get consent audit trail
     */
    public function getConsentHistory(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $consentHistory = $this->consentService->getConsentAuditTrail($customer->id);
        
        return response()->json(['consent_history' => $consentHistory]);
    }
    
    /**
     * Update marketing consent preferences
     */
    public function updateMarketingConsent(Request $request): JsonResponse
    {
        $customer = $this->getCustomerFromRequest($request);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'email_marketing' => 'boolean',
            'sms_marketing' => 'boolean',
            'analytics' => 'boolean',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $consents = $request->only(['email_marketing', 'sms_marketing', 'analytics']);
        
        $results = $this->gdprService->updateConsentPreferences(
            $customer->id,
            $consents,
            $request->ip(),
            $request->userAgent()
        );
        
        return response()->json([
            'message' => 'Marketing consent preferences updated',
            'results' => $results,
        ]);
    }
    
    /**
     * Get customer from request (supports both authenticated users and token-based access)
     */
    protected function getCustomerFromRequest(Request $request): ?Customer
    {
        // If user is authenticated, get their customer record
        if (Auth::check()) {
            return Auth::user()->customer;
        }
        
        // For token-based access (from emails), verify token
        if ($request->has('token') && $request->has('customer_id')) {
            // This would verify a secure token sent via email
            // Implementation depends on your token system
            return Customer::find($request->input('customer_id'));
        }
        
        return null;
    }
    
    /**
     * Get privacy rights information
     */
    protected function getPrivacyRights(): array
    {
        return [
            'right_to_access' => [
                'title' => 'Right to Access',
                'description' => 'You have the right to request access to your personal data.',
                'article' => 'GDPR Article 15',
            ],
            'right_to_rectification' => [
                'title' => 'Right to Rectification',
                'description' => 'You have the right to correct inaccurate personal data.',
                'article' => 'GDPR Article 16',
            ],
            'right_to_erasure' => [
                'title' => 'Right to Erasure (Right to be Forgotten)',
                'description' => 'You have the right to request deletion of your personal data.',
                'article' => 'GDPR Article 17',
            ],
            'right_to_portability' => [
                'title' => 'Right to Data Portability',
                'description' => 'You have the right to receive your data in a portable format.',
                'article' => 'GDPR Article 20',
            ],
            'right_to_restrict' => [
                'title' => 'Right to Restrict Processing',
                'description' => 'You have the right to limit how we process your data.',
                'article' => 'GDPR Article 18',
            ],
            'right_to_object' => [
                'title' => 'Right to Object',
                'description' => 'You have the right to object to processing of your data.',
                'article' => 'GDPR Article 21',
            ],
        ];
    }
}