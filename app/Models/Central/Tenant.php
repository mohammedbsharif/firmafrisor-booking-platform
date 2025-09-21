<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends Model implements TenantWithDatabase
{
    use HasFactory, SoftDeletes, HasDatabase, HasDomains;

    protected $connection = 'mysql'; // Central database

    protected $fillable = [
        'name',
        'slug',
        'database',
        'email',
        'phone',
        'business_type',
        'timezone',
        'currency',
        'locale',
        'status',
        'plan',
        'monthly_price',
        'trial_ends_at',
        'subscription_ends_at',
        'last_payment_at',
        'max_users',
        'max_locations',
        'max_services',
        'max_monthly_bookings',
        'features',
        'settings',
        'branding',
        'current_monthly_bookings',
        'storage_used_mb',
        'last_activity_at',
        'data_processor_agreement',
        'gdpr_accepted_at',
        'gdpr_settings',
    ];

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
        'last_payment_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'gdpr_accepted_at' => 'datetime',
        'features' => 'array',
        'settings' => 'array',
        'branding' => 'array',
        'gdpr_settings' => 'array',
        'monthly_price' => 'decimal:2',
        'storage_used_mb' => 'decimal:2',
    ];

    protected $attributes = [
        'status' => 'trial',
        'plan' => 'basic',
        'timezone' => 'Europe/Copenhagen',
        'currency' => 'DKK',
        'locale' => 'da_DK',
        'monthly_price' => 0,
        'max_users' => 5,
        'max_locations' => 1,
        'max_services' => 50,
        'max_monthly_bookings' => 1000,
        'current_monthly_bookings' => 0,
        'storage_used_mb' => 0,
        'settings' => '{}',
        'branding' => '{}',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($tenant) {
            if (empty($tenant->slug)) {
                $tenant->slug = Str::slug($tenant->name);
            }

            if (empty($tenant->database)) {
                $tenant->database = 'tenant_' . $tenant->slug . '_' . Str::random(8);
            }

            // Set trial period (14 days)
            if (empty($tenant->trial_ends_at)) {
                $tenant->trial_ends_at = now()->addDays(14);
            }
        });

        static::created(function ($tenant) {
            // Create default domain
            $tenant->domains()->create([
                'domain' => $tenant->slug . config('tenancy.domain_suffix'),
                'is_primary' => true,
            ]);

            // Create tenant database and run migrations
            if (config('tenancy.create_database')) {
                $tenant->createDatabase();
            }

            if (config('tenancy.migrate_on_create')) {
                $tenant->migrate();
            }
        });
    }

    /**
     * Get the tenant's domains
     */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    /**
     * Get the primary domain for this tenant
     */
    public function primaryDomain()
    {
        return $this->domains()->where('is_primary', true)->first();
    }

    /**
     * Get the usage statistics for the tenant.
     */
    public function usageStats(): HasMany
    {
        return $this->hasMany(TenantUsageStat::class);
    }

    /**
     * Check if tenant is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Check if tenant is in trial period.
     */
    public function isTrial(): bool
    {
        return $this->status === 'trial' &&
               $this->trial_ends_at &&
               $this->trial_ends_at->isFuture();
    }

    /**
     * Check if trial has expired.
     */
    public function isTrialExpired(): bool
    {
        return $this->status === 'trial' &&
               $this->trial_ends_at &&
               $this->trial_ends_at->isPast();
    }

    /**
     * Check if subscription has expired.
     */
    public function isSubscriptionExpired(): bool
    {
        return $this->subscription_ends_at &&
               $this->subscription_ends_at->isPast();
    }

    /**
     * Check if tenant subscription is active
     */
    public function hasActiveSubscription(): bool
    {
        return in_array($this->status, ['active', 'trial']) &&
               ($this->subscription_ends_at === null || $this->subscription_ends_at->isFuture());
    }

    /**
     * Get tenant's full URL
     */
    public function getUrlAttribute(): string
    {
        $domain = $this->primaryDomain();
        return $domain ? 'https://' . $domain->domain : '';
    }

    /**
     * Get tenant settings with defaults
     */
    public function getSetting(string $key, $default = null)
    {
        return data_get($this->settings, $key, $default);
    }

    /**
     * Set tenant setting
     */
    public function setSetting(string $key, $value): void
    {
        $settings = $this->settings;
        data_set($settings, $key, $value);
        $this->update(['settings' => $settings]);
    }

    /**
     * Get branding configuration
     */
    public function getBranding(string $key, $default = null)
    {
        return data_get($this->branding, $key, $default);
    }

    /**
     * Set branding configuration
     */
    public function setBranding(string $key, $value): void
    {
        $branding = $this->branding;
        data_set($branding, $key, $value);
        $this->update(['branding' => $branding]);
    }

    /**
     * Check if feature is enabled.
     */
    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features ?? []);
    }

    /**
     * Check if tenant has reached monthly booking limit.
     */
    public function hasReachedBookingLimit(): bool
    {
        return $this->current_monthly_bookings >= $this->max_monthly_bookings;
    }

    /**
     * Increment monthly booking count.
     */
    public function incrementBookingCount(): void
    {
        $this->increment('current_monthly_bookings');
    }

    /**
     * Reset monthly booking count (called monthly).
     */
    public function resetMonthlyBookingCount(): void
    {
        $this->update(['current_monthly_bookings' => 0]);
    }

    /**
     * Update last activity timestamp.
     */
    public function updateLastActivity(): void
    {
        $this->update(['last_activity_at' => now()]);
    }

    /**
     * Scope for active tenants.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for trial tenants.
     */
    public function scopeTrial($query)
    {
        return $query->where('status', 'trial');
    }

    /**
     * Scope for suspended tenants.
     */
    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended');
    }

    /**
     * Scope for tenants with expiring trials.
     */
    public function scopeTrialExpiring($query, int $days = 7)
    {
        return $query->where('status', 'trial')
                    ->where('trial_ends_at', '<=', now()->addDays($days))
                    ->where('trial_ends_at', '>', now());
    }

    /**
     * Scope for tenants with expiring subscriptions.
     */
    public function scopeSubscriptionExpiring($query, int $days = 7)
    {
        return $query->whereNotNull('subscription_ends_at')
                    ->where('subscription_ends_at', '<=', now()->addDays($days))
                    ->where('subscription_ends_at', '>', now());
    }

    /**
     * Get tenant usage for a specific metric.
     */
    public function getUsage(string $metric, \Carbon\Carbon $date = null)
    {
        $date = $date ?? now();

        return $this->usageStats()
                   ->where('metric', $metric)
                   ->where('date', $date->format('Y-m-d'))
                   ->first()?->value ?? 0;
    }

    /**
     * Record usage metric.
     */
    public function recordUsage(string $metric, int $value, array $metadata = []): void
    {
        $this->usageStats()->updateOrCreate(
            [
                'date' => now()->format('Y-m-d'),
                'metric' => $metric,
            ],
            [
                'value' => $value,
                'metadata' => $metadata,
            ]
        );
    }

    /**
     * Get the tenant key name.
     */
    public function getTenantKeyName(): string
    {
        return 'id';
    }

    /**
     * Get the tenant key.
     */
    public function getTenantKey()
    {
        return $this->getAttribute($this->getTenantKeyName());
    }

    /**
     * Get internal tenant key.
     */
    public function getInternal(string $key)
    {
        return $this->getAttribute($key);
    }

    /**
     * Set internal tenant key.
     */
    public function setInternal(string $key, $value): void
    {
        $this->setAttribute($key, $value);
    }

    /**
     * Run tenant creation logic.
     */
    public function run(callable $callback)
    {
        return tenancy()->run($this, $callback);
    }
}