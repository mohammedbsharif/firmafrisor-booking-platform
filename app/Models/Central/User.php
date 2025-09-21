<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, SoftDeletes;

    protected $connection = 'mysql'; // Central database

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'is_active',
        'last_login_at',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the tenants this user has access to
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_users')
                    ->withPivot(['role', 'permissions', 'is_active'])
                    ->withTimestamps();
    }

    /**
     * Check if user can access a specific tenant
     */
    public function canAccessTenant(Tenant $tenant): bool
    {
        if ($this->hasRole('super-admin')) {
            return true;
        }

        return $this->tenants()
                    ->where('tenant_id', $tenant->id)
                    ->wherePivot('is_active', true)
                    ->exists();
    }

    /**
     * Get user's role for a specific tenant
     */
    public function getTenantRole(Tenant $tenant): ?string
    {
        $tenantUser = $this->tenants()
                          ->where('tenant_id', $tenant->id)
                          ->first();

        return $tenantUser ? $tenantUser->pivot->role : null;
    }

    /**
     * Check if user has specific permission for a tenant
     */
    public function canInTenant(string $permission, Tenant $tenant): bool
    {
        if ($this->hasRole('super-admin')) {
            return true;
        }

        $tenantUser = $this->tenants()
                          ->where('tenant_id', $tenant->id)
                          ->first();

        if (!$tenantUser || !$tenantUser->pivot->is_active) {
            return false;
        }

        $permissions = json_decode($tenantUser->pivot->permissions, true) ?? [];

        return in_array($permission, $permissions) ||
               in_array('*', $permissions);
    }

    /**
     * Add user to tenant with role and permissions
     */
    public function addToTenant(Tenant $tenant, string $role, array $permissions = []): void
    {
        $this->tenants()->syncWithoutDetaching([
            $tenant->id => [
                'role' => $role,
                'permissions' => json_encode($permissions),
                'is_active' => true,
            ]
        ]);
    }

    /**
     * Remove user from tenant
     */
    public function removeFromTenant(Tenant $tenant): void
    {
        $this->tenants()->detach($tenant->id);
    }
}