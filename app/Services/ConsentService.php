<?php

namespace App\Services;

use App\Models\Tenant\Customer;
use App\Models\Tenant\ConsentRecord;
use App\Models\Tenant\PrivacySettings;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ConsentService
{
    /**
     * Grant consent for a customer
     */
    public function grantConsent(
        int $customerId,
        string $consentType,
        string $legalBasis,
        ?string $ip = null,
        ?string $userAgent = null,
        ?array $details = null,
        ?Carbon $expiresAt = null
    ): ConsentRecord {
        // Withdraw any existing consent first to maintain audit trail
        $this->withdrawConsent($customerId, $consentType, 'Updated consent');
        
        $consent = ConsentRecord::recordConsent(
            $customerId,
            $consentType,
            $legalBasis,
            $ip,
            $userAgent,
            $details,
            $expiresAt
        );
        
        Log::info('Consent granted', [
            'customer_id' => $customerId,
            'consent_type' => $consentType,
            'legal_basis' => $legalBasis,
            'consent_id' => $consent->id,
        ]);
        
        return $consent;
    }
    
    /**
     * Withdraw consent for a customer
     */
    public function withdrawConsent(
        int $customerId,
        string $consentType,
        ?string $reason = null
    ): bool {
        $consent = ConsentRecord::where('customer_id', $customerId)
            ->where('consent_type', $consentType)
            ->where('consent_status', 'granted')
            ->first();
            
        if (!$consent) {
            return false;
        }
        
        $success = $consent->withdraw($reason);
        
        if ($success) {
            Log::info('Consent withdrawn', [
                'customer_id' => $customerId,
                'consent_type' => $consentType,
                'reason' => $reason,
                'consent_id' => $consent->id,
            ]);
        }
        
        return $success;
    }
    
    /**
     * Check if customer has valid consent for specific type
     */
    public function hasValidConsent(int $customerId, string $consentType): bool
    {
        $consent = ConsentRecord::where('customer_id', $customerId)
            ->where('consent_type', $consentType)
            ->active()
            ->first();
            
        return $consent && $consent->isValid();
    }
    
    /**
     * Get all active consents for customer
     */
    public function getActiveConsents(int $customerId): array
    {
        return ConsentRecord::where('customer_id', $customerId)
            ->active()
            ->get()
            ->mapWithKeys(function ($consent) {
                return [$consent->consent_type => [
                    'granted_at' => $consent->granted_at,
                    'expires_at' => $consent->expires_at,
                    'legal_basis' => $consent->legal_basis,
                    'details' => $consent->consent_details,
                ]];
            })
            ->toArray();
    }
    
    /**
     * Bulk update consents from form submission
     */
    public function updateConsentsFromForm(
        int $customerId,
        array $formData,
        string $ip = null,
        string $userAgent = null
    ): array {
        $results = [];
        
        // Define consent mappings
        $consentMappings = [
            'marketing_email' => ConsentRecord::TYPE_MARKETING_EMAIL,
            'marketing_sms' => ConsentRecord::TYPE_MARKETING_SMS,
            'analytics' => ConsentRecord::TYPE_ANALYTICS,
            'cookies_functional' => ConsentRecord::TYPE_COOKIES,
            'third_party' => ConsentRecord::TYPE_THIRD_PARTY,
        ];
        
        foreach ($consentMappings as $formField => $consentType) {
            if (array_key_exists($formField, $formData)) {
                if ($formData[$formField]) {
                    // Grant consent
                    $this->grantConsent(
                        $customerId,
                        $consentType,
                        ConsentRecord::BASIS_CONSENT,
                        $ip,
                        $userAgent
                    );
                    $results[$consentType] = 'granted';
                } else {
                    // Withdraw consent
                    $this->withdrawConsent($customerId, $consentType, 'User preference update');
                    $results[$consentType] = 'withdrawn';
                }
            }
        }
        
        return $results;
    }
    
    /**
     * Process cookie consent
     */
    public function processCookieConsent(
        int $customerId,
        array $cookiePreferences,
        string $ip = null,
        string $userAgent = null
    ): array {
        $results = [];
        
        // Update privacy settings with cookie preferences
        $privacySettings = PrivacySettings::firstOrCreate(['customer_id' => $customerId]);
        $privacySettings->updateCookiePreferences($cookiePreferences);
        
        // Grant/withdraw consents based on cookie preferences
        foreach ($cookiePreferences as $cookieType => $allowed) {
            $consentType = $this->mapCookieTypeToConsent($cookieType);
            
            if ($consentType) {
                if ($allowed) {
                    $this->grantConsent(
                        $customerId,
                        $consentType,
                        ConsentRecord::BASIS_CONSENT,
                        $ip,
                        $userAgent,
                        ['cookie_type' => $cookieType]
                    );
                    $results[$cookieType] = 'granted';
                } else {
                    $this->withdrawConsent($customerId, $consentType, 'Cookie preference update');
                    $results[$cookieType] = 'withdrawn';
                }
            }
        }
        
        return $results;
    }
    
    /**
     * Map cookie type to consent type
     */
    protected function mapCookieTypeToConsent(string $cookieType): ?string
    {
        $mapping = [
            'analytics' => ConsentRecord::TYPE_ANALYTICS,
            'marketing' => ConsentRecord::TYPE_MARKETING_EMAIL,
            'functional' => ConsentRecord::TYPE_COOKIES,
            'advertising' => ConsentRecord::TYPE_THIRD_PARTY,
        ];
        
        return $mapping[$cookieType] ?? null;
    }
    
    /**
     * Check if customer can receive marketing communications
     */
    public function canReceiveMarketing(int $customerId, string $channel = 'email'): bool
    {
        $consentType = $channel === 'sms' 
            ? ConsentRecord::TYPE_MARKETING_SMS 
            : ConsentRecord::TYPE_MARKETING_EMAIL;
            
        return $this->hasValidConsent($customerId, $consentType);
    }
    
    /**
     * Check marketing consent status for all channels
     */
    public function getMarketingConsentStatus(int $customerId): array
    {
        return [
            'email' => $this->hasValidConsent($customerId, ConsentRecord::TYPE_MARKETING_EMAIL),
            'sms' => $this->hasValidConsent($customerId, ConsentRecord::TYPE_MARKETING_SMS),
            'analytics' => $this->hasValidConsent($customerId, ConsentRecord::TYPE_ANALYTICS),
        ];
    }
    
    /**
     * Expire old consents that are past their expiration date
     */
    public function expireOldConsents(): int
    {
        $expired = ConsentRecord::where('consent_status', 'granted')
            ->where('expires_at', '<=', now())
            ->get();
            
        $count = 0;
        foreach ($expired as $consent) {
            if ($consent->checkExpiration()) {
                $count++;
            }
        }
        
        if ($count > 0) {
            Log::info('Expired old consents', ['count' => $count]);
        }
        
        return $count;
    }
    
    /**
     * Get consent audit trail for customer
     */
    public function getConsentAuditTrail(int $customerId): array
    {
        return ConsentRecord::where('customer_id', $customerId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($consent) {
                return [
                    'id' => $consent->id,
                    'type' => $consent->consent_type,
                    'status' => $consent->consent_status,
                    'legal_basis' => $consent->legal_basis,
                    'granted_at' => $consent->granted_at,
                    'withdrawn_at' => $consent->withdrawn_at,
                    'expires_at' => $consent->expires_at,
                    'ip_address' => $consent->consent_ip,
                    'is_valid' => $consent->isValid(),
                ];
            })
            ->toArray();
    }
    
    /**
     * Initialize default consents for new customer
     */
    public function initializeCustomerConsents(
        int $customerId,
        string $ip = null,
        string $userAgent = null
    ): array {
        $results = [];
        
        // Grant essential service consent (required for using the service)
        $this->grantConsent(
            $customerId,
            ConsentRecord::TYPE_SERVICE,
            ConsentRecord::BASIS_CONTRACT,
            $ip,
            $userAgent,
            ['reason' => 'Service usage requires consent for booking management']
        );
        $results[ConsentRecord::TYPE_SERVICE] = 'granted';
        
        // Create privacy settings with defaults
        PrivacySettings::createForCustomer($customerId);
        
        return $results;
    }
    
    /**
     * Validate consent requirements before processing
     */
    public function validateConsentForAction(int $customerId, string $action): bool
    {
        $requiredConsents = [
            'send_marketing_email' => [ConsentRecord::TYPE_MARKETING_EMAIL],
            'send_marketing_sms' => [ConsentRecord::TYPE_MARKETING_SMS],
            'analytics_tracking' => [ConsentRecord::TYPE_ANALYTICS],
            'create_booking' => [ConsentRecord::TYPE_SERVICE],
        ];
        
        if (!isset($requiredConsents[$action])) {
            return true; // No specific consent required
        }
        
        foreach ($requiredConsents[$action] as $consentType) {
            if (!$this->hasValidConsent($customerId, $consentType)) {
                return false;
            }
        }
        
        return true;
    }
}