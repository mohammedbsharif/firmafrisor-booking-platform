<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, SoftDeletes, LogsActivity;

    protected $connection = 'tenant'; // Tenant database

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'phone',
        'avatar',
        'role',
        'permissions',
        'employee_id',
        'hourly_rate',
        'commission_rates',
        'hire_date',
        'is_active',
        'working_hours',
        'break_preferences',
        'service_specialties',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_enabled',
        'two_factor_disabled_at',
        'backup_codes_used',
        'backup_codes_generated_at',
        'require_2fa',
        'trusted_devices',
        'last_login_at',
        'last_login_ip',
        'last_security_check',
        'account_locked',
        'account_locked_at',
        'account_locked_reason',
        'failed_login_attempts',
        'last_failed_login_at',
        'password_changed_at',
        'password_expired',
        'password_expires_at',
        'must_change_password',
        'max_concurrent_sessions',
        'force_logout_at',
        'notification_preferences',
        'timezone',
        'locale',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'backup_codes_used',
        'trusted_devices',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'hire_date' => 'date',
        'is_active' => 'boolean',
        'account_locked' => 'boolean',
        'account_locked_at' => 'datetime',
        'failed_login_attempts' => 'integer',
        'last_failed_login_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'password_expired' => 'boolean',
        'password_expires_at' => 'datetime',
        'must_change_password' => 'boolean',
        'two_factor_confirmed_at' => 'datetime',
        'two_factor_enabled' => 'boolean',
        'two_factor_disabled_at' => 'datetime',
        'backup_codes_generated_at' => 'datetime',
        'require_2fa' => 'boolean',
        'max_concurrent_sessions' => 'integer',
        'force_logout_at' => 'datetime',
        'last_security_check' => 'datetime',
        'password' => 'hashed',
        'permissions' => 'array',
        'working_hours' => 'array',
        'break_preferences' => 'array',
        'service_specialties' => 'array',
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'backup_codes_used' => 'encrypted:array',
        'trusted_devices' => 'encrypted:array',
        'notification_preferences' => 'array',
        'commission_rates' => 'array',
        'hourly_rate' => 'decimal:2',
    ];

    protected $attributes = [
        'is_active' => true,
        'role' => 'staff',
        'timezone' => 'Europe/Copenhagen',
        'locale' => 'da_DK',
    ];

    /**
     * Get activity log options
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'role', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get the bookings assigned to this staff member
     */
    public function assignedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'assigned_staff_id');
    }

    /**
     * Get the bookings created by this user
     */
    public function createdBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'created_by_user_id');
    }

    /**
     * Get availability rules for this user (if staff)
     */
    public function availabilityRules(): HasMany
    {
        return $this->hasMany(AvailabilityRule::class);
    }

    /**
     * Get blackout dates for this user (if staff)
     */
    public function blackoutDates(): HasMany
    {
        return $this->hasMany(BlackoutDate::class);
    }

    /**
     * Get notification preference
     */
    public function getNotificationPreference(string $key, $default = null)
    {
        return data_get($this->notification_preferences, $key, $default);
    }

    /**
     * Set notification preference
     */
    public function setNotificationPreference(string $key, $value): void
    {
        $preferences = $this->notification_preferences ?? [];
        data_set($preferences, $key, $value);
        $this->update(['notification_preferences' => $preferences]);
    }

    /**
     * Get full name
     */
    public function getFullNameAttribute(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    /**
     * Check if user is staff
     */
    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'manager', 'staff']);
    }

    /**
     * Check if user is admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user is manager
     */
    public function isManager(): bool
    {
        return in_array($this->role, ['admin', 'manager']);
    }

    /**
     * Check if user has two-factor authentication enabled
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_enabled && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Check if user account is locked
     */
    public function isAccountLocked(): bool
    {
        return $this->account_locked;
    }

    /**
     * Check if password has expired
     */
    public function isPasswordExpired(): bool
    {
        return $this->password_expired ||
               ($this->password_expires_at && $this->password_expires_at->isPast());
    }

    /**
     * Check if user must change password
     */
    public function mustChangePassword(): bool
    {
        return $this->must_change_password || $this->isPasswordExpired();
    }

    /**
     * Check if 2FA is required for this user
     */
    public function requiresTwoFactor(): bool
    {
        return $this->require_2fa || $this->isAdmin();
    }

    /**
     * Check if device is trusted
     */
    public function isDeviceTrusted(string $deviceFingerprint): bool
    {
        $trustedDevices = $this->trusted_devices ?? [];
        return in_array($deviceFingerprint, $trustedDevices);
    }

    /**
     * Add trusted device
     */
    public function addTrustedDevice(string $deviceFingerprint): void
    {
        $trustedDevices = $this->trusted_devices ?? [];
        if (!in_array($deviceFingerprint, $trustedDevices)) {
            $trustedDevices[] = $deviceFingerprint;
            $this->update(['trusted_devices' => $trustedDevices]);
        }
    }

    /**
     * Remove trusted device
     */
    public function removeTrustedDevice(string $deviceFingerprint): void
    {
        $trustedDevices = $this->trusted_devices ?? [];
        $trustedDevices = array_filter($trustedDevices, fn($device) => $device !== $deviceFingerprint);
        $this->update(['trusted_devices' => array_values($trustedDevices)]);
    }

    /**
     * Lock user account
     */
    public function lockAccount(string $reason = null): void
    {
        $this->update([
            'account_locked' => true,
            'account_locked_at' => now(),
            'account_locked_reason' => $reason,
        ]);
    }

    /**
     * Unlock user account
     */
    public function unlockAccount(): void
    {
        $this->update([
            'account_locked' => false,
            'account_locked_at' => null,
            'account_locked_reason' => null,
            'failed_login_attempts' => 0,
            'last_failed_login_at' => null,
        ]);
    }

    /**
     * Increment failed login attempts
     */
    public function incrementFailedLoginAttempts(): void
    {
        $attempts = $this->failed_login_attempts + 1;
        $this->update([
            'failed_login_attempts' => $attempts,
            'last_failed_login_at' => now(),
        ]);

        // Auto-lock after 5 failed attempts
        if ($attempts >= 5) {
            $this->lockAccount('Too many failed login attempts');
        }
    }

    /**
     * Reset failed login attempts
     */
    public function resetFailedLoginAttempts(): void
    {
        $this->update([
            'failed_login_attempts' => 0,
            'last_failed_login_at' => null,
        ]);
    }

    /**
     * Force password change
     */
    public function forcePasswordChange(): void
    {
        $this->update(['must_change_password' => true]);
    }

    /**
     * Enable two-factor authentication
     */
    public function enableTwoFactor(): void
    {
        $this->update([
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
            'two_factor_disabled_at' => null,
        ]);
    }

    /**
     * Disable two-factor authentication
     */
    public function disableTwoFactor(): void
    {
        $this->update([
            'two_factor_enabled' => false,
            'two_factor_disabled_at' => now(),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'backup_codes_used' => null,
        ]);
    }

    /**
     * Check if user can perform service
     */
    public function canPerformService(int $serviceId): bool
    {
        $specialties = $this->service_specialties ?? [];
        return empty($specialties) || in_array($serviceId, $specialties);
    }

    /**
     * Get available time slots for booking (if staff)
     */
    public function getAvailableSlots(\DateTime $date, int $duration): array
    {
        if (!$this->isStaff()) {
            return [];
        }

        // This will be implemented in the booking service
        return app('BookingService')->getAvailableSlots($this, $date, $duration);
    }

    /**
     * Scope for active users
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for staff users
     */
    public function scopeStaff($query)
    {
        return $query->whereIn('role', ['admin', 'manager', 'staff']);
    }

    /**
     * Scope for admins
     */
    public function scopeAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    /**
     * Scope for managers
     */
    public function scopeManagers($query)
    {
        return $query->whereIn('role', ['admin', 'manager']);
    }

    /**
     * Update last login information
     */
    public function updateLastLogin(string $ip): void
    {
        $this->update([
            'last_login_at' => now(),
            'last_login_ip' => $ip,
        ]);
    }

    /**
     * Get user sessions
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    /**
     * Get active sessions
     */
    public function activeSessions(): HasMany
    {
        return $this->sessions()->where('expires_at', '>', now());
    }

    /**
     * Get login attempts
     */
    public function loginAttempts(): HasMany
    {
        return $this->hasMany(LoginAttempt::class, 'email', 'email');
    }

    /**
     * Get password history
     */
    public function passwordHistory(): HasMany
    {
        return $this->hasMany(PasswordHistory::class);
    }

    /**
     * Get security events
     */
    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class);
    }
}