<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Contracts\Domain as DomainContract;

class Domain extends Model implements DomainContract
{
    use HasFactory;

    protected $connection = 'mysql'; // Central database

    protected $fillable = [
        'domain',
        'tenant_id',
        'is_primary',
        'is_verified',
        'verification_token',
        'verified_at',
        'ssl_info',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
        'ssl_info' => 'array',
    ];

    protected $attributes = [
        'is_verified' => false,
        'is_primary' => false,
    ];

    /**
     * Get the tenant that owns this domain
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the tenant ID for this domain
     */
    public function getTenantId(): string
    {
        return $this->tenant_id;
    }

    /**
     * Get the domain name
     */
    public function getDomain(): string
    {
        return $this->domain;
    }

    /**
     * Check if domain is verified.
     */
    public function isVerified(): bool
    {
        return $this->is_verified;
    }

    /**
     * Mark domain as verified.
     */
    public function markAsVerified(): void
    {
        $this->update([
            'is_verified' => true,
            'verified_at' => now(),
            'verification_token' => null,
        ]);
    }

    /**
     * Generate verification token.
     */
    public function generateVerificationToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->update(['verification_token' => $token]);
        return $token;
    }

    /**
     * Update SSL information.
     */
    public function updateSslInfo(array $sslInfo): void
    {
        $this->update(['ssl_info' => $sslInfo]);
    }

    /**
     * Scope for verified domains.
     */
    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    /**
     * Scope for primary domains.
     */
    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }
}