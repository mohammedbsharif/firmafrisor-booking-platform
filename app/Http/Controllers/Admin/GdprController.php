<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\GdprService;
use App\Services\DataRetentionService;
use App\Services\ErasureService;
use App\Models\Tenant\Customer;
use App\Models\Tenant\DataSubjectRequest;
use App\Models\Tenant\ConsentRecord;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class GdprController extends Controller
{
    protected GdprService $gdprService;
    protected DataRetentionService $retentionService;
    protected ErasureService $erasureService;
    
    public function __construct(
        GdprService $gdprService,
        DataRetentionService $retentionService,
        ErasureService $erasureService
    ) {
        $this->gdprService = $gdprService;
        $this->retentionService = $retentionService;
        $this->erasureService = $erasureService;
        
        // Ensure admin access
        $this->middleware('auth');
        $this->middleware('can:manage-gdpr');
    }
    
    /**
     * GDPR compliance dashboard
     */
    public function dashboard(): JsonResponse
    {
        $from = now()->subMonth();
        $to = now();
        
        $complianceReport = $this->gdprService->generateComplianceReport($from, $to);
        $retentionSummary = $this->retentionService->getRetentionSummary();
        $scheduledDeletions = $this->retentionService->getScheduledDeletions();
        
        return response()->json([
            'compliance_report' => $complianceReport,
            'retention_summary' => $retentionSummary,
            'scheduled_deletions' => $scheduledDeletions,
            'quick_stats' => [
                'pending_requests' => DataSubjectRequest::pending()->count(),
                'overdue_requests' => DataSubjectRequest::overdue()->count(),
                'customers_with_consent' => Customer::whereNotNull('gdpr_consent_at')->count(),
                'anonymized_customers' => Customer::anonymized()->count(),
            ],
        ]);
    }
    
    /**
     * Get all data subject requests
     */
    public function getDataSubjectRequests(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'sometimes|in:pending,in_progress,completed,rejected,expired',
            'type' => 'sometimes|in:access,rectification,erasure,portability,restrict,object',
            'overdue_only' => 'sometimes|boolean',
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $query = DataSubjectRequest::with(['customer', 'assignedTo'])
            ->orderBy('created_at', 'desc');
            
        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }
        
        if ($request->has('type')) {
            $query->where('request_type', $request->input('type'));
        }
        
        if ($request->boolean('overdue_only')) {
            $query->overdue();
        }
        
        $perPage = $request->input('per_page', 20);
        $requests = $query->paginate($perPage);
        
        return response()->json([
            'requests' => $requests->items(),
            'pagination' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }
    
    /**
     * Get specific data subject request
     */
    public function getDataSubjectRequest(string $requestUuid): JsonResponse
    {
        $request = DataSubjectRequest::with(['customer', 'assignedTo'])
            ->where('request_uuid', $requestUuid)
            ->first();
            
        if (!$request) {
            return response()->json(['error' => 'Request not found'], 404);
        }
        
        return response()->json(['request' => $request]);
    }
    
    /**
     * Assign data subject request to staff member
     */
    public function assignRequest(Request $request, string $requestUuid): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'assigned_to' => 'required|exists:users,id',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $dataRequest = DataSubjectRequest::where('request_uuid', $requestUuid)->first();
        
        if (!$dataRequest) {
            return response()->json(['error' => 'Request not found'], 404);
        }
        
        $dataRequest->assignTo($request->input('assigned_to'));
        
        return response()->json([
            'message' => 'Request assigned successfully',
            'request' => $dataRequest->fresh(['assignedTo']),
        ]);
    }
    
    /**
     * Add note to data subject request
     */
    public function addRequestNote(Request $request, string $requestUuid): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'note' => 'required|string|max:2000',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $dataRequest = DataSubjectRequest::where('request_uuid', $requestUuid)->first();
        
        if (!$dataRequest) {
            return response()->json(['error' => 'Request not found'], 404);
        }
        
        $note = '[' . auth()->user()->name . '] ' . $request->input('note');
        $dataRequest->addNote($note);
        
        return response()->json([
            'message' => 'Note added successfully',
            'request' => $dataRequest->fresh(),
        ]);
    }
    
    /**
     * Complete data subject request
     */
    public function completeRequest(Request $request, string $requestUuid): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'response_data' => 'sometimes|array',
            'export_file_path' => 'sometimes|string',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $dataRequest = DataSubjectRequest::where('request_uuid', $requestUuid)->first();
        
        if (!$dataRequest) {
            return response()->json(['error' => 'Request not found'], 404);
        }
        
        $dataRequest->complete(
            $request->input('response_data'),
            $request->input('export_file_path')
        );
        
        return response()->json([
            'message' => 'Request completed successfully',
            'request' => $dataRequest->fresh(),
        ]);
    }
    
    /**
     * Reject data subject request
     */
    public function rejectRequest(Request $request, string $requestUuid): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $dataRequest = DataSubjectRequest::where('request_uuid', $requestUuid)->first();
        
        if (!$dataRequest) {
            return response()->json(['error' => 'Request not found'], 404);
        }
        
        $dataRequest->reject($request->input('reason'));
        
        return response()->json([
            'message' => 'Request rejected',
            'request' => $dataRequest->fresh(),
        ]);
    }
    
    /**
     * Search customers for GDPR management
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:3',
            'type' => 'sometimes|in:email,phone,name',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $query = $request->input('query');
        $type = $request->input('type', 'email');
        
        $customers = collect();
        
        switch ($type) {
            case 'email':
                $customer = Customer::findByEmailHash($query);
                if ($customer) {
                    $customers->push($customer);
                }
                break;
                
            case 'phone':
                $customer = Customer::findByPhoneHash($query);
                if ($customer) {
                    $customers->push($customer);
                }
                break;
                
            case 'name':
                // For name search, we'd need to implement searchable encryption
                // or maintain a separate searchable index
                break;
        }
        
        $results = $customers->map(function ($customer) {
            return [
                'id' => $customer->id,
                'email' => $customer->email,
                'name' => $customer->full_name,
                'phone' => $customer->phone,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'has_gdpr_consent' => $customer->hasGdprConsent(),
                'is_anonymized' => $customer->isAnonymized(),
                'last_booking_at' => $customer->last_booking_at,
            ];
        });
        
        return response()->json(['customers' => $results]);
    }
    
    /**
     * Get customer GDPR status
     */
    public function getCustomerGdprStatus(int $customerId): JsonResponse
    {
        $customer = Customer::find($customerId);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $status = $this->gdprService->getCustomerComplianceStatus($customerId);
        
        return response()->json(['status' => $status]);
    }
    
    /**
     * Run data retention cleanup
     */
    public function runDataRetention(): JsonResponse
    {
        try {
            $results = $this->retentionService->processDataRetention();
            
            return response()->json([
                'message' => 'Data retention cleanup completed',
                'results' => $results,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Data retention cleanup failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Preview customer erasure
     */
    public function previewErasure(int $customerId): JsonResponse
    {
        $customer = Customer::find($customerId);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $canErase = $this->erasureService->canEraseCustomer($customer);
        
        return response()->json([
            'customer' => [
                'id' => $customer->id,
                'email' => $customer->email,
                'name' => $customer->full_name,
            ],
            'erasure_assessment' => $canErase,
        ]);
    }
    
    /**
     * Execute customer erasure
     */
    public function executeErasure(Request $request, int $customerId): JsonResponse
    {
        $customer = Customer::find($customerId);
        
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }
        
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000',
            'confirm' => 'required|accepted',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        try {
            $results = $this->erasureService->processErasure(
                $customer,
                $request->input('reason') . ' (Executed by: ' . auth()->user()->name . ')'
            );
            
            return response()->json([
                'message' => 'Customer erasure completed',
                'results' => $results,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Customer erasure failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Get GDPR compliance report
     */
    public function getComplianceReport(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'from' => 'sometimes|date',
            'to' => 'sometimes|date|after:from',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        $from = $request->has('from') 
            ? Carbon::parse($request->input('from'))
            : now()->subMonth();
            
        $to = $request->has('to')
            ? Carbon::parse($request->input('to'))
            : now();
            
        $report = $this->gdprService->generateComplianceReport($from, $to);
        
        return response()->json(['report' => $report]);
    }
    
    /**
     * Get consent statistics
     */
    public function getConsentStatistics(): JsonResponse
    {
        $stats = [
            'total_customers' => Customer::count(),
            'customers_with_consent' => Customer::whereNotNull('gdpr_consent_at')->count(),
            'consent_by_type' => ConsentRecord::active()
                ->groupBy('consent_type')
                ->selectRaw('consent_type, count(*) as count')
                ->pluck('count', 'consent_type'),
            'withdrawn_consents_last_30_days' => ConsentRecord::withdrawn()
                ->where('withdrawn_at', '>=', now()->subDays(30))
                ->count(),
            'marketing_opt_in_rate' => [
                'email' => $this->getMarketingOptInRate('email'),
                'sms' => $this->getMarketingOptInRate('sms'),
            ],
        ];
        
        return response()->json(['statistics' => $stats]);
    }
    
    /**
     * Export GDPR compliance data
     */
    public function exportComplianceData(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'format' => 'in:csv,json,xlsx',
            'from' => 'sometimes|date',
            'to' => 'sometimes|date|after:from',
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        // This would generate a comprehensive export file
        // For now, return the report data
        $from = $request->has('from') 
            ? Carbon::parse($request->input('from'))
            : now()->subMonth();
            
        $to = $request->has('to')
            ? Carbon::parse($request->input('to'))
            : now();
            
        $report = $this->gdprService->generateComplianceReport($from, $to);
        
        return response()->json([
            'message' => 'Compliance data exported',
            'download_url' => '#', // Would be actual download URL
            'report' => $report,
        ]);
    }
    
    /**
     * Calculate marketing opt-in rate
     */
    protected function getMarketingOptInRate(string $channel): float
    {
        $totalCustomers = Customer::count();
        
        if ($totalCustomers === 0) {
            return 0.0;
        }
        
        $field = $channel === 'sms' ? 'allow_sms_marketing' : 'allow_email_marketing';
        
        $optedIn = Customer::join('privacy_settings', 'customers.id', '=', 'privacy_settings.customer_id')
            ->where("privacy_settings.{$field}", true)
            ->count();
            
        return round(($optedIn / $totalCustomers) * 100, 2);
    }
}