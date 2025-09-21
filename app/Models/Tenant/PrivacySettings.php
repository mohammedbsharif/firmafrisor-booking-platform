<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacySettings extends Model
{
    protected $connection = 'tenant';
    
    protected $fillable = [
        'customer_id',
        'allow_email_marketing',
        'allow_sms_marketing',
        'allow_phone_marketing',
        'allow_postal_marketing',
        'allow_analytics',
        'allow_personalization',
        'allow_third_party_sharing',
        'allow_automated_decisions',
        'cookie_preferences',
        'data_retention_preference',
        'email_frequency',
        'sms_frequency',
    ];
    
    protected $casts = [
        'allow_email_marketing' => 'boolean',
        'allow_sms_marketing' => 'boolean',
        'allow_phone_marketing' => 'boolean',
        'allow_postal_marketing' => 'boolean',
        'allow_analytics' => 'boolean',
        'allow_personalization' => 'boolean',
        'allow_third_party_sharing' => 'boolean',
        'allow_automated_decisions' => 'boolean',
        'cookie_preferences' => 'array',
    ];
    
    protected $attributes = [
        'allow_email_marketing' => false,
        'allow_sms_marketing' => false,
        'allow_phone_marketing' => false,
        'allow_postal_marketing' => false,
        'allow_analytics' => true,
        'allow_personalization' => true,
        'allow_third_party_sharing' => false,
        'allow_automated_decisions' => true,
        'data_retention_preference' => 'standard',
        'email_frequency' => 'monthly',
        'sms_frequency' => 'urgent_only',
    ];
    
    /**
     * Get the customer that owns the privacy settings
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
    
    /**
     * Check if customer allows email marketing
     */
    public function allowsEmailMarketing(): bool
    {
        return $this->allow_email_marketing === true;
    }
    
    /**
     * Check if customer allows SMS marketing
     */
    public function allowsSmsMarketing(): bool
    {
        return $this->allow_sms_marketing === true;
    }
    
    /**
     * Check if customer allows any marketing
     */
    public function allowsMarketing(): bool
    {
        return $this->allow_email_marketing || 
               $this->allow_sms_marketing || 
               $this->allow_phone_marketing || 
               $this->allow_postal_marketing;
    }
    
    /**
     * Check if customer allows analytics
     */
    public function allowsAnalytics(): bool
    {
        return $this->allow_analytics === true;
    }
    
    /**
     * Check if customer allows personalization
     */
    public function allowsPersonalization(): bool
    {
        return $this->allow_personalization === true;
    }
    
    /**
     * Check if customer allows third party sharing
     */
    public function allowsThirdPartySharing(): bool
    {
        return $this->allow_third_party_sharing === true;
    }
    
    /**
     * Check if customer allows automated decisions
     */
    public function allowsAutomatedDecisions(): bool
    {
        return $this->allow_automated_decisions === true;
    }
    
    /**
     * Update marketing preferences
     */
    public function updateMarketingPreferences(array $preferences): bool
    {
        $allowedFields = [
            'allow_email_marketing',
            'allow_sms_marketing',
            'allow_phone_marketing',
            'allow_postal_marketing',
            'email_frequency',
            'sms_frequency',
        ];
        
        $updates = array_intersect_key($preferences, array_flip($allowedFields));
        
        return $this->update($updates);
    }
    
    /**
     * Update privacy preferences
     */
    public function updatePrivacyPreferences(array $preferences): bool
    {
        $allowedFields = [
            'allow_analytics',
            'allow_personalization',
            'allow_third_party_sharing',
            'allow_automated_decisions',
            'data_retention_preference',
        ];
        
        $updates = array_intersect_key($preferences, array_flip($allowedFields));
        
        return $this->update($updates);
    }
    
    /**
     * Update cookie preferences
     */
    public function updateCookiePreferences(array $cookiePreferences): bool
    {
        return $this->update(['cookie_preferences' => $cookiePreferences]);
    }
    
    /**
     * Get retention period in days based on preference
     */
    public function getRetentionDays(): int
    {
        $periods = [
            'minimum' => 365,   // 1 year
            'standard' => 1095, // 3 years
            'extended' => 2555, // 7 years
        ];
        
        return $periods[$this->data_retention_preference] ?? $periods['standard'];
    }
    
    /**
     * Get marketing summary
     */
    public function getMarketingSummary(): array
    {
        return [
            'email' => [
                'allowed' => $this->allow_email_marketing,
                'frequency' => $this->email_frequency,
            ],
            'sms' => [
                'allowed' => $this->allow_sms_marketing,
                'frequency' => $this->sms_frequency,
            ],
            'phone' => [
                'allowed' => $this->allow_phone_marketing,
            ],
            'postal' => [
                'allowed' => $this->allow_postal_marketing,
            ],
        ];
    }
    
    /**
     * Get privacy summary
     */
    public function getPrivacySummary(): array
    {
        return [
            'analytics' => $this->allow_analytics,
            'personalization' => $this->allow_personalization,
            'third_party_sharing' => $this->allow_third_party_sharing,
            'automated_decisions' => $this->allow_automated_decisions,
            'data_retention_preference' => $this->data_retention_preference,
            'retention_days' => $this->getRetentionDays(),
        ];
    }
    
    /**
     * Create default privacy settings for customer
     */
    public static function createForCustomer(int $customerId, array $preferences = []): self
    {
        return static::create(array_merge(
            ['customer_id' => $customerId],
            $preferences
        ));
    }
}