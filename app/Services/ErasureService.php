<?php

namespace App\Services;

use App\Models\Tenant\Customer;
use App\Models\Tenant\ConsentRecord;
use App\Models\Tenant\DataSubjectRequest;
use App\Models\Tenant\PrivacySettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class ErasureService
{
    /**
     * Process complete customer data erasure (Right to be Forgotten)
     */
    public function processErasure(Customer $customer, string $reason = 'Customer request'): array
    {
        $results = [
            'customer_id' => $customer->id,
            'email' => $customer->email, // Store for logging before erasure
            'reason' => $reason,
            'started_at' => now(),
            'steps_completed' => [],
            'errors' => [],
        ];
        
        try {
            DB::beginTransaction();
            
            // Step 1: Cancel future bookings
            $this->cancelFutureBookings($customer, $results);
            
            // Step 2: Anonymize or delete historical data
            $this->processHistoricalData($customer, $results);
            
            // Step 3: Delete or anonymize related records
            $this->processRelatedRecords($customer, $results);
            
            // Step 4: Clean up file uploads and exports
            $this->cleanupFiles($customer, $results);
            
            // Step 5: Anonymize the customer record
            $this->anonymizeCustomerRecord($customer, $results);
            
            // Step 6: Create audit trail
            $this->createErasureAuditTrail($customer, $results);
            
            DB::commit();
            
            $results['completed_at'] = now();
            $results['status'] = 'completed';
            
            Log::info('Customer data erasure completed', $results);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            $results['status'] = 'failed';
            $results['error'] = $e->getMessage();
            $results['failed_at'] = now();
            
            Log::error('Customer data erasure failed', $results);
            
            throw $e;
        }
        
        return $results;
    }
    
    /**
     * Cancel all future bookings
     */
    protected function cancelFutureBookings(Customer $customer, array &$results): void
    {
        try {
            $futureBookings = $customer->bookings()
                ->whereIn('status', ['confirmed', 'pending'])
                ->where('scheduled_at', '>', now())
                ->get();
            
            $cancelledCount = 0;
            foreach ($futureBookings as $booking) {
                $booking->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'customer_data_erasure',
                    'internal_notes' => 'Cancelled due to GDPR data erasure request',
                ]);
                
                // Notify staff about cancellation
                // This would trigger email notifications to staff
                
                $cancelledCount++;
            }
            
            $results['steps_completed'][] = [
                'step' => 'cancel_future_bookings',
                'bookings_cancelled' => $cancelledCount,
                'completed_at' => now(),
            ];
            
        } catch (\Exception $e) {
            $results['errors'][] = [
                'step' => 'cancel_future_bookings',
                'error' => $e->getMessage(),
            ];
            throw $e;
        }
    }
    
    /**
     * Process historical booking data
     */
    protected function processHistoricalData(Customer $customer, array &$results): void
    {
        try {
            $completedBookings = $customer->bookings()
                ->where('status', 'completed')
                ->get();
            
            $anonymizedCount = 0;
            $deletedCount = 0;
            
            foreach ($completedBookings as $booking) {
                // Keep bookings from last 5 years for accounting (Danish law)
                if ($booking->completed_at && $booking->completed_at->greaterThan(now()->subYears(5))) {
                    // Anonymize but keep for accounting
                    $booking->update([
                        'notes' => 'ANONYMIZED',
                        'internal_notes' => 'Customer data anonymized for GDPR compliance',
                        'customer_notes' => null,
                    ]);
                    $anonymizedCount++;
                } else {
                    // Old enough to delete completely
                    $booking->delete();
                    $deletedCount++;
                }
            }
            
            $results['steps_completed'][] = [
                'step' => 'process_historical_data',
                'bookings_anonymized' => $anonymizedCount,
                'bookings_deleted' => $deletedCount,
                'completed_at' => now(),
            ];
            
        } catch (\Exception $e) {
            $results['errors'][] = [
                'step' => 'process_historical_data',
                'error' => $e->getMessage(),
            ];
            throw $e;
        }
    }
    
    /**
     * Process related records (consents, privacy settings, etc.)
     */
    protected function processRelatedRecords(Customer $customer, array &$results): void
    {
        try {
            $deletedRecords = [];
            
            // Delete privacy settings
            $privacySettingsCount = PrivacySettings::where('customer_id', $customer->id)->delete();
            $deletedRecords['privacy_settings'] = $privacySettingsCount;
            
            // Keep consent records for audit trail (required by GDPR)
            // But mark them as related to erased customer
            $consentCount = ConsentRecord::where('customer_id', $customer->id)
                ->update([
                    'consent_details' => DB::raw("JSON_SET(COALESCE(consent_details, '{}'), '$.customer_erased', 1)"),
                    'updated_at' => now(),
                ]);
            $deletedRecords['consents_marked'] = $consentCount;
            
            // Delete reminders
            $remindersCount = $customer->reminders()->delete();
            $deletedRecords['reminders'] = $remindersCount;
            
            // Delete action tokens
            $tokensCount = $customer->actionTokens()->delete();
            $deletedRecords['action_tokens'] = $tokensCount;
            
            $results['steps_completed'][] = [
                'step' => 'process_related_records',
                'deleted_records' => $deletedRecords,
                'completed_at' => now(),
            ];
            
        } catch (\Exception $e) {
            $results['errors'][] = [
                'step' => 'process_related_records',
                'error' => $e->getMessage(),
            ];
            throw $e;
        }
    }
    
    /**
     * Clean up files related to customer
     */
    protected function cleanupFiles(Customer $customer, array &$results): void
    {
        try {
            $deletedFiles = [];
            
            // Delete customer data exports
            $exportPattern = "exports/customer_{$customer->id}_*";
            $exportFiles = Storage::disk('local')->glob($exportPattern);
            foreach ($exportFiles as $file) {
                Storage::disk('local')->delete($file);
                $deletedFiles[] = $file;
            }
            
            // Delete any uploaded customer documents (if implemented)
            $documentsPattern = "customer-documents/{$customer->id}/*";
            $documentFiles = Storage::disk('local')->glob($documentsPattern);
            foreach ($documentFiles as $file) {
                Storage::disk('local')->delete($file);
                $deletedFiles[] = $file;
            }
            
            $results['steps_completed'][] = [
                'step' => 'cleanup_files',
                'files_deleted' => count($deletedFiles),
                'deleted_files' => $deletedFiles,
                'completed_at' => now(),
            ];
            
        } catch (\Exception $e) {
            $results['errors'][] = [
                'step' => 'cleanup_files',
                'error' => $e->getMessage(),
            ];
            // Don't throw here - file cleanup is not critical
        }
    }
    
    /**
     * Anonymize the customer record itself
     */
    protected function anonymizeCustomerRecord(Customer $customer, array &$results): void
    {
        try {
            // Store original data for audit
            $originalData = [
                'email' => $customer->email,
                'phone' => $customer->phone,
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
            ];
            
            // Anonymize the customer record
            $customer->anonymize();
            
            // Mark as erased
            $customer->update([
                'status' => 'inactive',
                'notes' => 'Customer data erased due to GDPR request',
            ]);
            
            $results['steps_completed'][] = [
                'step' => 'anonymize_customer_record',
                'original_email' => $originalData['email'],
                'anonymized_at' => $customer->gdpr_anonymized_at,
                'completed_at' => now(),
            ];
            
        } catch (\Exception $e) {
            $results['errors'][] = [
                'step' => 'anonymize_customer_record',
                'error' => $e->getMessage(),
            ];
            throw $e;
        }
    }
    
    /**
     * Create comprehensive audit trail
     */
    protected function createErasureAuditTrail(Customer $customer, array $results): void
    {
        try {
            // Create main audit log entry
            DB::table('audit_logs')->insert([
                'tenant_id' => $customer->tenant_id ?? tenant('id'),
                'staff_id' => null, // System action
                'action' => 'gdpr_data_erasure',
                'entity_type' => 'customer',
                'entity_id' => $customer->id,
                'old_values' => json_encode([
                    'status' => 'active',
                    'email' => $results['email'],
                ]),
                'new_values' => json_encode([
                    'status' => 'erased',
                    'anonymized_at' => $customer->gdpr_anonymized_at,
                ]),
                'ip_address' => request()->ip() ? inet_pton(request()->ip()) : null,
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            // Update any pending data subject requests
            DataSubjectRequest::where('customer_id', $customer->id)
                ->where('request_type', DataSubjectRequest::TYPE_ERASURE)
                ->whereIn('status', ['pending', 'in_progress'])
                ->update([
                    'status' => DataSubjectRequest::STATUS_COMPLETED,
                    'completed_at' => now(),
                    'response_data' => json_encode($results),
                ]);
            
            $results['steps_completed'][] = [
                'step' => 'create_audit_trail',
                'audit_created' => true,
                'completed_at' => now(),
            ];
            
        } catch (\Exception $e) {
            $results['errors'][] = [
                'step' => 'create_audit_trail',
                'error' => $e->getMessage(),
            ];
            // Don't throw here - audit trail failure shouldn't stop erasure
        }
    }
    
    /**
     * Check if customer data can be erased
     */
    public function canEraseCustomer(Customer $customer): array
    {
        $canErase = true;
        $reasons = [];
        
        // Check for active bookings
        $activeBookings = $customer->bookings()
            ->whereIn('status', ['confirmed', 'in_progress'])
            ->count();
            
        if ($activeBookings > 0) {
            $canErase = false;
            $reasons[] = "Customer has {$activeBookings} active booking(s)";
        }
        
        // Check for recent completed bookings (accounting requirements)
        $recentBookings = $customer->bookings()
            ->where('status', 'completed')
            ->where('completed_at', '>', now()->subYears(5))
            ->count();
            
        if ($recentBookings > 0) {
            $reasons[] = "Customer has {$recentBookings} booking(s) within accounting retention period (5 years). Data will be anonymized but kept for legal compliance.";
        }
        
        // Check for outstanding payments (would be implemented with payment system)
        // $outstandingPayments = $customer->payments()->where('status', 'pending')->count();
        
        // Check for active legal holds
        // This would check against any legal hold system
        
        return [
            'can_erase' => $canErase,
            'reasons' => $reasons,
            'will_anonymize_instead' => !$canErase && $recentBookings > 0,
        ];
    }
    
    /**
     * Partial erasure for specific data categories
     */
    public function partialErasure(Customer $customer, array $categories): array
    {
        $results = [
            'customer_id' => $customer->id,
            'categories' => $categories,
            'started_at' => now(),
            'completed_categories' => [],
            'errors' => [],
        ];
        
        try {
            DB::beginTransaction();
            
            foreach ($categories as $category) {
                switch ($category) {
                    case 'marketing_data':
                        $this->eraseMarketingData($customer, $results);
                        break;
                        
                    case 'communication_history':
                        $this->eraseCommunicationHistory($customer, $results);
                        break;
                        
                    case 'preferences':
                        $this->erasePreferences($customer, $results);
                        break;
                        
                    case 'notes':
                        $this->eraseNotes($customer, $results);
                        break;
                        
                    default:
                        $results['errors'][] = "Unknown category: {$category}";
                }
            }
            
            DB::commit();
            
            $results['completed_at'] = now();
            $results['status'] = 'completed';
            
        } catch (\Exception $e) {
            DB::rollBack();
            $results['status'] = 'failed';
            $results['error'] = $e->getMessage();
        }
        
        return $results;
    }
    
    /**
     * Erase marketing-related data
     */
    protected function eraseMarketingData(Customer $customer, array &$results): void
    {
        // Withdraw marketing consents
        ConsentRecord::where('customer_id', $customer->id)
            ->whereIn('consent_type', [
                ConsentRecord::TYPE_MARKETING_EMAIL,
                ConsentRecord::TYPE_MARKETING_SMS,
            ])
            ->update([
                'consent_status' => 'withdrawn',
                'withdrawn_at' => now(),
            ]);
            
        // Update privacy settings
        PrivacySettings::where('customer_id', $customer->id)
            ->update([
                'allow_email_marketing' => false,
                'allow_sms_marketing' => false,
                'allow_phone_marketing' => false,
                'allow_postal_marketing' => false,
            ]);
            
        $results['completed_categories'][] = 'marketing_data';
    }
    
    /**
     * Erase communication history
     */
    protected function eraseCommunicationHistory(Customer $customer, array &$results): void
    {
        $customer->reminders()->delete();
        $results['completed_categories'][] = 'communication_history';
    }
    
    /**
     * Erase customer preferences
     */
    protected function erasePreferences(Customer $customer, array &$results): void
    {
        $customer->update([
            'service_preferences' => null,
            'allergies_conditions' => null,
        ]);
        
        $results['completed_categories'][] = 'preferences';
    }
    
    /**
     * Erase customer notes
     */
    protected function eraseNotes(Customer $customer, array &$results): void
    {
        $customer->update(['notes' => null]);
        
        // Also erase notes from bookings
        $customer->bookings()->update([
            'notes' => null,
            'customer_notes' => null,
        ]);
        
        $results['completed_categories'][] = 'notes';
    }
    
    /**
     * Get erasure statistics
     */
    public function getErasureStatistics(Carbon $from = null, Carbon $to = null): array
    {
        $from = $from ?? now()->subMonth();
        $to = $to ?? now();
        
        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'erasure_requests' => [
                'total' => DataSubjectRequest::ofType(DataSubjectRequest::TYPE_ERASURE)
                    ->whereBetween('created_at', [$from, $to])
                    ->count(),
                'completed' => DataSubjectRequest::ofType(DataSubjectRequest::TYPE_ERASURE)
                    ->where('status', DataSubjectRequest::STATUS_COMPLETED)
                    ->whereBetween('completed_at', [$from, $to])
                    ->count(),
                'rejected' => DataSubjectRequest::ofType(DataSubjectRequest::TYPE_ERASURE)
                    ->where('status', DataSubjectRequest::STATUS_REJECTED)
                    ->whereBetween('created_at', [$from, $to])
                    ->count(),
            ],
            'customers_anonymized' => Customer::anonymized()
                ->whereBetween('gdpr_anonymized_at', [$from, $to])
                ->count(),
            'average_processing_time_hours' => DataSubjectRequest::ofType(DataSubjectRequest::TYPE_ERASURE)
                ->where('status', DataSubjectRequest::STATUS_COMPLETED)
                ->whereBetween('completed_at', [$from, $to])
                ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, created_at, completed_at)) as avg_hours')
                ->value('avg_hours'),
        ];
    }
}