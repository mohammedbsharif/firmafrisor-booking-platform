<?php

namespace App\Models\Tenant;

use App\Traits\EncryptedAttributes;
use App\Traits\GdprCompliant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Customer extends Model
{
    use EncryptedAttributes, GdprCompliant, SoftDeletes, LogsActivity;

    protected $connection = 'tenant';

    /**
     * Encrypted attributes for GDPR compliance
     */
    protected $encrypted = [
        'first_name',
        'last_name',
        'email',
        'phone',
    ];

    /**
     * GDPR sensitive fields
     */
    protected $gdprFields = [
        'first_name',
        'last_name',
        'email',
        'phone',
    ];

    /**
     * Data retention period in days (7 years for accounting)
     */
    protected $retentionPeriod = 2555;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'email_hash',
        'phone',
        'phone_hash',
        'gender',
        'date_of_birth',
        'preferred_language',
        'email_notifications',
        'sms_notifications',
        'marketing_emails',
        'marketing_sms',
        'service_preferences',
        'allergies_conditions',
        'notes',
        'referral_source',
        'status',
        'is_vip',
        'loyalty_points',
        'total_spent',
        'total_visits',
        'last_visit_at',
        'last_booking_at',
        'last_contact_at',
        'gdpr_consent_at',
        'gdpr_consent_ip',
        'gdpr_anonymized_at',
        'consent_preferences',
        'first_visit_date',
        'average_booking_value',
        'days_since_last_visit',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'email_notifications' => 'boolean',
        'sms_notifications' => 'boolean',
        'marketing_emails' => 'boolean',
        'marketing_sms' => 'boolean',
        'is_vip' => 'boolean',
        'service_preferences' => 'array',
        'allergies_conditions' => 'array',
        'consent_preferences' => 'array',
        'last_visit_at' => 'datetime',
        'last_booking_at' => 'datetime',
        'last_contact_at' => 'datetime',
        'gdpr_consent_at' => 'datetime',
        'gdpr_anonymized_at' => 'datetime',
        'first_visit_date' => 'date',
        'total_spent' => 'decimal:2',
        'average_booking_value' => 'decimal:2',
    ];

    protected $attributes = [
        'status' => 'active',
        'email_notifications' => true,
        'sms_notifications' => true,
        'marketing_emails' => false,
        'marketing_sms' => false,
        'is_vip' => false,
        'loyalty_points' => 0,
        'total_spent' => 0,
        'total_visits' => 0,
        'days_since_last_visit' => 0,
        'preferred_language' => 'da_DK',
    ];

    /**
     * Get activity log options
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'is_vip', 'total_spent', 'total_visits'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($customer) {
            // Create searchable hashes for encrypted fields
            if (isset($customer->attributes['email']) && !empty($customer->attributes['email'])) {
                $customer->email_hash = $customer->createSearchableHash($customer->attributes['email']);
            }
            if (isset($customer->attributes['phone']) && !empty($customer->attributes['phone'])) {
                $customer->phone_hash = $customer->createSearchableHash($customer->attributes['phone']);
            }
        });
    }

    /**
     * Get the bookings for this customer
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Get action tokens for this customer
     */
    public function actionTokens(): HasMany
    {
        return $this->hasMany(ActionToken::class);
    }

    /**
     * Get reminders for this customer
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /**
     * Get decrypted first name
     */
    public function getFirstNameAttribute(): ?string
    {
        return $this->getEncryptedAttribute('first_name');
    }

    /**
     * Set encrypted first name
     */
    public function setFirstNameAttribute(?string $value): void
    {
        $this->setEncryptedAttribute('first_name', $value);
    }

    /**
     * Get decrypted last name
     */
    public function getLastNameAttribute(): ?string
    {
        return $this->getEncryptedAttribute('last_name');
    }

    /**
     * Set encrypted last name
     */
    public function setLastNameAttribute(?string $value): void
    {
        $this->setEncryptedAttribute('last_name', $value);
    }

    /**
     * Get decrypted email
     */
    public function getEmailAttribute(): ?string
    {
        return $this->getEncryptedAttribute('email');
    }

    /**
     * Set encrypted email
     */
    public function setEmailAttribute(?string $value): void
    {
        $this->setEncryptedAttribute('email', $value);
    }

    /**
     * Get decrypted phone
     */
    public function getPhoneAttribute(): ?string
    {
        return $this->getEncryptedAttribute('phone');
    }

    /**
     * Set encrypted phone
     */
    public function setPhoneAttribute(?string $value): void
    {
        $this->setEncryptedAttribute('phone', $value);
    }

    /**
     * Get full name
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    /**
     * Check if customer has GDPR consent
     */
    public function hasGdprConsent(): bool
    {
        return $this->gdpr_consent_at !== null;
    }

    /**
     * Record GDPR consent
     */
    public function recordGdprConsent(string $ip, array $preferences = []): void
    {
        $this->update([
            'gdpr_consent_at' => now(),
            'gdpr_consent_ip' => $ip,
            'consent_preferences' => $preferences,
        ]);
    }

    /**
     * Update customer statistics after booking
     */
    public function updateBookingStats(float $amount): void
    {
        $this->increment('total_visits');
        $this->increment('total_spent', $amount);

        // Update average booking value
        $this->update([
            'average_booking_value' => $this->total_spent / $this->total_visits,
            'last_booking_at' => now(),
            'last_visit_at' => now(),
            'days_since_last_visit' => 0,
        ]);

        // Set first visit date if this is the first booking
        if ($this->total_visits === 1) {
            $this->update(['first_visit_date' => now()->toDateString()]);
        }
    }

    /**
     * Update days since last visit (run daily)
     */
    public function updateDaysSinceLastVisit(): void
    {
        if ($this->last_visit_at) {
            $days = now()->diffInDays($this->last_visit_at);
            $this->update(['days_since_last_visit' => $days]);
        }
    }

    /**
     * Add loyalty points
     */
    public function addLoyaltyPoints(int $points): void
    {
        $this->increment('loyalty_points', $points);
    }

    /**
     * Deduct loyalty points
     */
    public function deductLoyaltyPoints(int $points): void
    {
        $this->decrement('loyalty_points', $points);
    }

    /**
     * Check if customer is active
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Check if customer is VIP
     */
    public function isVip(): bool
    {
        return $this->is_vip;
    }

    /**
     * Promote to VIP status
     */
    public function promoteToVip(): void
    {
        $this->update(['is_vip' => true]);
    }

    /**
     * Find customer by email hash
     */
    public static function findByEmailHash(string $email): ?self
    {
        $hash = (new static)->createSearchableHash($email);
        return static::where('email_hash', $hash)->first();
    }

    /**
     * Find customer by phone hash
     */
    public static function findByPhoneHash(string $phone): ?self
    {
        $hash = (new static)->createSearchableHash($phone);
        return static::where('phone_hash', $hash)->first();
    }

    /**
     * Scope for active customers
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for VIP customers
     */
    public function scopeVip($query)
    {
        return $query->where('is_vip', true);
    }

    /**
     * Scope for customers with high lifetime value
     */
    public function scopeHighValue($query, float $minAmount = 1000)
    {
        return $query->where('total_spent', '>=', $minAmount);
    }

    /**
     * Scope for recent customers
     */
    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('last_visit_at', '>=', now()->subDays($days));
    }

    /**
     * Scope for customers who haven't visited recently
     */
    public function scopeInactive($query, int $days = 90)
    {
        return $query->where('last_visit_at', '<=', now()->subDays($days))
                    ->orWhereNull('last_visit_at');
    }

    /**
     * Scope for customers eligible for re-engagement
     */
    public function scopeReEngagement($query, int $minDays = 60, int $maxDays = 180)
    {
        return $query->whereBetween('days_since_last_visit', [$minDays, $maxDays])
                    ->where('total_visits', '>', 1);
    }

    /**
     * Scope for customers who opted in to marketing
     */
    public function scopeMarketingOptIn($query, string $channel = 'email')
    {
        $field = $channel === 'sms' ? 'marketing_sms' : 'marketing_emails';
        return $query->where($field, true);
    }
}