<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class ConsentRecord extends Model
{
    protected $connection = 'tenant';
    
    protected $fillable = [
        'customer_id',
        'consent_type',
        'consent_status',
        'consent_details',
        'legal_basis',
        'consent_ip',
        'user_agent',
        'granted_at',
        'withdrawn_at',
        'expires_at',
        'privacy_policy_version',
        'terms_version',
    ];
    
    protected $casts = [
        'consent_details' => 'array',
        'granted_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
    
    // Consent types constants
    public const TYPE_SERVICE = 'service';
    public const TYPE_MARKETING_EMAIL = 'marketing_email';
    public const TYPE_MARKETING_SMS = 'marketing_sms';
    public const TYPE_ANALYTICS = 'analytics';
    public const TYPE_COOKIES = 'cookies';
    public const TYPE_THIRD_PARTY = 'third_party';
    
    // Legal basis constants
    public const BASIS_CONSENT = 'consent';
    public const BASIS_CONTRACT = 'contract';
    public const BASIS_LEGAL_OBLIGATION = 'legal_obligation';
    public const BASIS_VITAL_INTERESTS = 'vital_interests';
    public const BASIS_PUBLIC_TASK = 'public_task';
    public const BASIS_LEGITIMATE_INTERESTS = 'legitimate_interests';
    
    /**
     * Get the customer that owns the consent record
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
    
    /**
     * Scope for active consents
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('consent_status', 'granted')
                    ->where(function ($q) {
                        $q->whereNull('expires_at')
                          ->orWhere('expires_at', '>', now());
                    });
    }
    
    /**
     * Scope for withdrawn consents
     */
    public function scopeWithdrawn(Builder $query): Builder
    {
        return $query->where('consent_status', 'withdrawn');
    }
    
    /**
     * Scope for expired consents
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('consent_status', 'expired')
                    ->orWhere('expires_at', '<=', now());
    }
    
    /**
     * Scope for specific consent type
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('consent_type', $type);
    }
    
    /**
     * Check if consent is currently valid
     */
    public function isValid(): bool
    {
        if ($this->consent_status !== 'granted') {
            return false;
        }
        
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Withdraw this consent
     */
    public function withdraw(string $reason = null): bool
    {
        return $this->update([
            'consent_status' => 'withdrawn',
            'withdrawn_at' => now(),
            'consent_details' => array_merge(
                $this->consent_details ?? [],
                ['withdrawal_reason' => $reason]
            ),
        ]);
    }
    
    /**
     * Check if consent is expired and mark as such
     */
    public function checkExpiration(): bool
    {
        if ($this->expires_at && $this->expires_at->isPast() && $this->consent_status === 'granted') {
            return $this->update(['consent_status' => 'expired']);
        }
        
        return false;
    }
    
    /**
     * Get consent summary for customer
     */
    public static function getCustomerConsentSummary(int $customerId): array
    {
        $consents = static::where('customer_id', $customerId)->get();
        
        $summary = [];
        foreach ($consents as $consent) {
            $summary[$consent->consent_type] = [
                'status' => $consent->consent_status,
                'granted_at' => $consent->granted_at,
                'withdrawn_at' => $consent->withdrawn_at,
                'expires_at' => $consent->expires_at,
                'is_valid' => $consent->isValid(),
                'legal_basis' => $consent->legal_basis,
            ];
        }
        
        return $summary;
    }
    
    /**
     * Create or update consent record
     */
    public static function recordConsent(
        int $customerId,
        string $consentType,
        string $legalBasis,
        ?string $ip = null,
        ?string $userAgent = null,
        ?array $details = null,
        ?Carbon $expiresAt = null
    ): self {
        return static::updateOrCreate(
            [
                'customer_id' => $customerId,
                'consent_type' => $consentType,
            ],
            [
                'consent_status' => 'granted',
                'legal_basis' => $legalBasis,
                'consent_ip' => $ip,
                'user_agent' => $userAgent,
                'granted_at' => now(),
                'withdrawn_at' => null,
                'expires_at' => $expiresAt,
                'consent_details' => $details,
                'privacy_policy_version' => config('gdpr.privacy_policy_version', '1.0'),
                'terms_version' => config('gdpr.terms_version', '1.0'),
            ]
        );
    }
}