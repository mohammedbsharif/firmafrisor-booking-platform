<?php

namespace App\Services;

use App\Models\Tenant\Customer;
use App\Models\Tenant\ConsentRecord;
use App\Models\Tenant\DataSubjectRequest;
use App\Models\Tenant\PrivacySettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DataRetentionService
{
    protected array $retentionPolicies = [
        'customer_data' => [
            'active_customers' => 2555, // 7 years (Danish accounting law)
            'inactive_customers' => 1095, // 3 years
            'anonymized_customers' => 365, // 1 year after anonymization
        ],
        'booking_data' => [
            'completed_bookings' => 1825, // 5 years (accounting)
            'cancelled_bookings' => 365, // 1 year
        ],
        'communication_data' => [
            'emails' => 1095, // 3 years
            'sms' => 365, // 1 year
            'marketing_communications' => 90, // 3 months after opt-out
        ],
        'consent_data' => [
            'active_consents' => null, // Keep while valid
            'withdrawn_consents' => 2555, // 7 years for legal compliance
        ],
        'audit_data' => [
            'gdpr_requests' => 2555, // 7 years
            'audit_logs' => 2555, // 7 years
            'security_events' => 365, // 1 year
        ],
        'session_data' => [
            'login_attempts' => 90, // 3 months
            'user_sessions' => 30, // 1 month
            'action_tokens' => 7, // 1 week
        ],
    ];
    
    /**
     * Process data retention for all data types
     */
    public function processDataRetention(): array
    {
        $results = [];
        
        try {
            DB::beginTransaction();
            
            // Process customer data retention
            $results['customers'] = $this->processCustomerRetention();
            
            // Process booking data retention
            $results['bookings'] = $this->processBookingRetention();
            
            // Process communication data retention
            $results['communications'] = $this->processCommunicationRetention();
            
            // Process consent data retention
            $results['consents'] = $this->processConsentRetention();
            
            // Process audit data retention
            $results['audit'] = $this->processAuditRetention();
            
            // Process session data retention
            $results['sessions'] = $this->processSessionRetention();
            
            DB::commit();
            
            Log::info('Data retention processing completed', $results);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Data retention processing failed', ['error' => $e->getMessage()]);
            throw $e;
        }
        
        return $results;
    }
    
    /**
     * Process customer data retention
     */
    protected function processCustomerRetention(): array
    {
        $results = [
            'anonymized' => 0,
            'deleted' => 0,
            'flagged_for_deletion' => 0,
        ];
        
        // 1. Anonymize inactive customers past retention period
        $inactiveCustomers = Customer::where('last_booking_at', '<', now()->subDays($this->retentionPolicies['customer_data']['inactive_customers']))
            ->orWhereNull('last_booking_at')
            ->where('created_at', '<', now()->subDays($this->retentionPolicies['customer_data']['inactive_customers']))
            ->whereNull('gdpr_anonymized_at')
            ->whereNotIn('status', ['blocked']) // Don't anonymize blocked customers (may need for legal reasons)
            ->get();
            
        foreach ($inactiveCustomers as $customer) {
            if ($this->canAnonymizeCustomer($customer)) {
                $customer->anonymize();
                $results['anonymized']++;
            }
        }
        
        // 2. Hard delete anonymized customers past anonymization retention
        $anonymizedCustomers = Customer::anonymized()
            ->where('gdpr_anonymized_at', '<', now()->subDays($this->retentionPolicies['customer_data']['anonymized_customers']))
            ->get();
            
        foreach ($anonymizedCustomers as $customer) {
            if ($this->canDeleteCustomer($customer)) {
                $customer->forceDelete(); // Permanent deletion
                $results['deleted']++;
            } else {
                $results['flagged_for_deletion']++;
            }
        }
        
        return $results;
    }
    
    /**
     * Process booking data retention
     */
    protected function processBookingRetention(): array
    {
        $results = [
            'cancelled_bookings_deleted' => 0,
            'old_bookings_anonymized' => 0,
        ];
        
        // Delete old cancelled bookings
        $oldCancelledBookings = DB::table('bookings')
            ->where('status', 'cancelled')
            ->where('created_at', '<', now()->subDays($this->retentionPolicies['booking_data']['cancelled_bookings']))
            ->delete();
            
        $results['cancelled_bookings_deleted'] = $oldCancelledBookings;
        
        // Anonymize very old completed bookings (keep for stats but remove PII)
        $veryOldBookings = DB::table('bookings')
            ->where('status', 'completed')
            ->where('completed_at', '<', now()->subDays($this->retentionPolicies['booking_data']['completed_bookings']))
            ->whereNotNull('notes')
            ->update([
                'notes' => 'ANONYMIZED',
                'internal_notes' => 'ANONYMIZED',
                'updated_at' => now(),
            ]);
            
        $results['old_bookings_anonymized'] = $veryOldBookings;
        
        return $results;
    }
    
    /**
     * Process communication data retention
     */
    protected function processCommunicationRetention(): array
    {
        $results = [
            'old_reminders_deleted' => 0,
            'old_emails_deleted' => 0,
        ];
        
        // Delete old reminders
        $oldReminders = DB::table('reminders')
            ->where('created_at', '<', now()->subDays($this->retentionPolicies['communication_data']['emails']))
            ->delete();
            
        $results['old_reminders_deleted'] = $oldReminders;
        
        // Delete old email logs (if exists)
        if (DB::getSchemaBuilder()->hasTable('email_logs')) {
            $oldEmails = DB::table('email_logs')
                ->where('created_at', '<', now()->subDays($this->retentionPolicies['communication_data']['emails']))
                ->delete();
                
            $results['old_emails_deleted'] = $oldEmails;
        }
        
        return $results;
    }
    
    /**
     * Process consent data retention
     */
    protected function processConsentRetention(): array
    {
        $results = [
            'expired_consents_cleaned' => 0,
            'old_withdrawn_consents_deleted' => 0,
        ];
        
        // Clean up very old withdrawn consents
        $oldWithdrawnConsents = ConsentRecord::withdrawn()
            ->where('withdrawn_at', '<', now()->subDays($this->retentionPolicies['consent_data']['withdrawn_consents']))
            ->delete();
            
        $results['old_withdrawn_consents_deleted'] = $oldWithdrawnConsents;
        
        return $results;
    }
    
    /**
     * Process audit data retention
     */
    protected function processAuditRetention(): array
    {
        $results = [
            'old_audit_logs_deleted' => 0,
            'old_security_events_deleted' => 0,
        ];
        
        // Delete old audit logs
        if (DB::getSchemaBuilder()->hasTable('audit_logs')) {
            $oldAuditLogs = DB::table('audit_logs')
                ->where('created_at', '<', now()->subDays($this->retentionPolicies['audit_data']['audit_logs']))
                ->delete();
                
            $results['old_audit_logs_deleted'] = $oldAuditLogs;
        }
        
        // Delete old security events
        if (DB::getSchemaBuilder()->hasTable('security_events')) {
            $oldSecurityEvents = DB::table('security_events')
                ->where('created_at', '<', now()->subDays($this->retentionPolicies['audit_data']['security_events']))
                ->delete();
                
            $results['old_security_events_deleted'] = $oldSecurityEvents;
        }
        
        return $results;
    }
    
    /**
     * Process session data retention
     */
    protected function processSessionRetention(): array
    {
        $results = [
            'old_login_attempts_deleted' => 0,
            'old_sessions_deleted' => 0,
            'expired_tokens_deleted' => 0,
        ];
        
        // Delete old login attempts
        if (DB::getSchemaBuilder()->hasTable('login_attempts')) {
            $oldLoginAttempts = DB::table('login_attempts')
                ->where('created_at', '<', now()->subDays($this->retentionPolicies['session_data']['login_attempts']))
                ->delete();
                
            $results['old_login_attempts_deleted'] = $oldLoginAttempts;
        }
        
        // Delete old user sessions
        if (DB::getSchemaBuilder()->hasTable('user_sessions')) {
            $oldSessions = DB::table('user_sessions')
                ->where('created_at', '<', now()->subDays($this->retentionPolicies['session_data']['user_sessions']))
                ->delete();
                
            $results['old_sessions_deleted'] = $oldSessions;
        }
        
        // Delete expired action tokens
        if (DB::getSchemaBuilder()->hasTable('action_tokens')) {
            $expiredTokens = DB::table('action_tokens')
                ->where('expires_at', '<', now())
                ->orWhere('created_at', '<', now()->subDays($this->retentionPolicies['session_data']['action_tokens']))
                ->delete();
                
            $results['expired_tokens_deleted'] = $expiredTokens;
        }
        
        return $results;
    }
    
    /**
     * Check if customer can be anonymized
     */
    protected function canAnonymizeCustomer(Customer $customer): bool
    {
        // Check for active bookings
        $hasActiveBookings = $customer->bookings()
            ->whereIn('status', ['confirmed', 'in_progress'])
            ->exists();
            
        if ($hasActiveBookings) {
            return false;
        }
        
        // Check for recent transactions (accounting requirements)
        $hasRecentTransactions = $customer->bookings()
            ->where('status', 'completed')
            ->where('completed_at', '>', now()->subYears(5)) // Danish accounting law
            ->exists();
            
        if ($hasRecentTransactions) {
            return false;
        }
        
        // Check for pending data requests
        $hasPendingRequests = DataSubjectRequest::where('customer_id', $customer->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->exists();
            
        if ($hasPendingRequests) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Check if customer can be permanently deleted
     */
    protected function canDeleteCustomer(Customer $customer): bool
    {
        // Must be anonymized first
        if (!$customer->isAnonymized()) {
            return false;
        }
        
        // Check for any remaining legal holds
        // This would be expanded based on business requirements
        
        return true;
    }
    
    /**
     * Get days until customer is eligible for deletion
     */
    public function getDaysUntilDeletion(Customer $customer): ?int
    {
        if ($customer->isAnonymized()) {
            $anonymizedDate = $customer->gdpr_anonymized_at;
            $deletionDate = $anonymizedDate->addDays($this->retentionPolicies['customer_data']['anonymized_customers']);
            
            if ($deletionDate->isFuture()) {
                return now()->diffInDays($deletionDate);
            }
            
            return 0; // Eligible for deletion now
        }
        
        $lastActivity = $customer->last_booking_at ?? $customer->created_at;
        $retentionDays = $customer->last_booking_at 
            ? $this->retentionPolicies['customer_data']['active_customers']
            : $this->retentionPolicies['customer_data']['inactive_customers'];
            
        $anonymizationDate = $lastActivity->addDays($retentionDays);
        
        if ($anonymizationDate->isFuture()) {
            return now()->diffInDays($anonymizationDate);
        }
        
        return 0; // Eligible for anonymization now
    }
    
    /**
     * Get scheduled deletions for next period
     */
    public function getScheduledDeletions(int $days = 30): array
    {
        $results = [
            'customers_for_anonymization' => [],
            'customers_for_deletion' => [],
        ];
        
        // Customers eligible for anonymization
        $forAnonymization = Customer::where(function ($query) {
            $query->where('last_booking_at', '<', now()->subDays($this->retentionPolicies['customer_data']['inactive_customers']))
                  ->orWhere(function ($q) {
                      $q->whereNull('last_booking_at')
                        ->where('created_at', '<', now()->subDays($this->retentionPolicies['customer_data']['inactive_customers']));
                  });
        })
        ->whereNull('gdpr_anonymized_at')
        ->limit(100)
        ->get();
        
        $results['customers_for_anonymization'] = $forAnonymization->map(function ($customer) {
            return [
                'id' => $customer->id,
                'email' => $customer->email,
                'last_activity' => $customer->last_booking_at ?? $customer->created_at,
                'days_inactive' => now()->diffInDays($customer->last_booking_at ?? $customer->created_at),
            ];
        })->toArray();
        
        // Anonymized customers eligible for deletion
        $forDeletion = Customer::anonymized()
            ->where('gdpr_anonymized_at', '<', now()->addDays($days)->subDays($this->retentionPolicies['customer_data']['anonymized_customers']))
            ->limit(100)
            ->get();
            
        $results['customers_for_deletion'] = $forDeletion->map(function ($customer) {
            return [
                'id' => $customer->id,
                'anonymized_at' => $customer->gdpr_anonymized_at,
                'days_since_anonymization' => now()->diffInDays($customer->gdpr_anonymized_at),
            ];
        })->toArray();
        
        return $results;
    }
    
    /**
     * Get retention policy for data type
     */
    public function getRetentionPolicy(string $dataType, string $category = null): ?int
    {
        if ($category) {
            return $this->retentionPolicies[$dataType][$category] ?? null;
        }
        
        return $this->retentionPolicies[$dataType] ?? null;
    }
    
    /**
     * Update retention policy
     */
    public function updateRetentionPolicy(string $dataType, string $category, int $days): void
    {
        if (!isset($this->retentionPolicies[$dataType])) {
            $this->retentionPolicies[$dataType] = [];
        }
        
        $this->retentionPolicies[$dataType][$category] = $days;
        
        Log::info('Retention policy updated', [
            'data_type' => $dataType,
            'category' => $category,
            'retention_days' => $days,
        ]);
    }
    
    /**
     * Get retention summary
     */
    public function getRetentionSummary(): array
    {
        return [
            'policies' => $this->retentionPolicies,
            'stats' => [
                'total_customers' => Customer::count(),
                'active_customers' => Customer::active()->count(),
                'anonymized_customers' => Customer::anonymized()->count(),
                'customers_eligible_for_anonymization' => $this->getEligibleForAnonymizationCount(),
                'customers_eligible_for_deletion' => $this->getEligibleForDeletionCount(),
            ],
        ];
    }
    
    /**
     * Get count of customers eligible for anonymization
     */
    protected function getEligibleForAnonymizationCount(): int
    {
        return Customer::where(function ($query) {
            $query->where('last_booking_at', '<', now()->subDays($this->retentionPolicies['customer_data']['inactive_customers']))
                  ->orWhere(function ($q) {
                      $q->whereNull('last_booking_at')
                        ->where('created_at', '<', now()->subDays($this->retentionPolicies['customer_data']['inactive_customers']));
                  });
        })
        ->whereNull('gdpr_anonymized_at')
        ->count();
    }
    
    /**
     * Get count of customers eligible for deletion
     */
    protected function getEligibleForDeletionCount(): int
    {
        return Customer::anonymized()
            ->where('gdpr_anonymized_at', '<', now()->subDays($this->retentionPolicies['customer_data']['anonymized_customers']))
            ->count();
    }
}