<?php

namespace App\Services;

use App\Models\Central\Tenant;
use App\Models\Central\Domain;
use App\Models\Central\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TenantService
{
    /**
     * Get current tenant from app context.
     */
    public function current(): ?Tenant
    {
        return app()->bound('tenant') ? app('tenant') : null;
    }

    /**
     * Find tenant by slug with caching.
     */
    public function findBySlug(string $slug): ?Tenant
    {
        $cacheKey = "tenant.slug.{$slug}";

        return Cache::remember($cacheKey, 300, function () use ($slug) {
            return Tenant::where('slug', $slug)
                        ->with(['domains'])
                        ->first();
        });
    }

    /**
     * Find tenant by domain with caching.
     */
    public function findByDomain(string $domain): ?Tenant
    {
        $cacheKey = "tenant.domain.{$domain}";

        return Cache::remember($cacheKey, 300, function () use ($domain) {
            $domainModel = Domain::where('domain', $domain)
                                ->with('tenant')
                                ->first();

            return $domainModel?->tenant;
        });
    }
    /**
     * Create a new tenant with all necessary setup
     */
    public function createTenant(array $data): Tenant
    {
        return DB::transaction(function () use ($data) {
            // Create tenant
            $tenant = Tenant::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'country' => $data['country'] ?? 'DK',
                'business_type' => $data['business_type'] ?? 'hairdressing',
                'subscription_plan' => $data['subscription_plan'] ?? 'basic',
                'trial_ends_at' => now()->addDays(14),
            ]);

            // Create admin user for tenant
            if (isset($data['admin'])) {
                $this->createTenantAdmin($tenant, $data['admin']);
            }

            // Set up default tenant configuration
            $this->setupDefaults($tenant);

            return $tenant;
        });
    }

    /**
     * Create admin user for tenant
     */
    protected function createTenantAdmin(Tenant $tenant, array $adminData): User
    {
        $admin = User::create([
            'name' => $adminData['name'],
            'email' => $adminData['email'],
            'password' => Hash::make($adminData['password']),
            'is_active' => true,
        ]);

        // Add admin to tenant with admin role
        $admin->addToTenant($tenant, 'admin', ['*']);

        return $admin;
    }

    /**
     * Set up default configurations for new tenant
     */
    protected function setupDefaults(Tenant $tenant): void
    {
        // Default settings
        $defaultSettings = [
            'booking' => [
                'advance_booking_days' => 30,
                'minimum_notice_hours' => 2,
                'default_duration' => 60,
                'auto_confirm' => false,
                'allow_cancellation_hours' => 24,
            ],
            'business' => [
                'timezone' => 'Europe/Copenhagen',
                'currency' => 'DKK',
                'language' => 'da',
                'date_format' => 'd/m/Y',
                'time_format' => 'H:i',
            ],
            'notifications' => [
                'booking_confirmation' => true,
                'booking_reminder' => true,
                'booking_cancellation' => true,
                'daily_summary' => true,
            ],
            'gdpr' => [
                'data_retention_days' => 365,
                'auto_delete_cancelled_bookings' => true,
                'require_consent' => true,
                'cookie_consent' => true,
            ],
        ];

        $tenant->update(['settings' => $defaultSettings]);

        // Default branding
        $defaultBranding = [
            'primary_color' => '#3B82F6',
            'secondary_color' => '#6B7280',
            'font_family' => 'Inter',
            'logo' => null,
            'custom_css' => '',
        ];

        $tenant->update(['branding' => $defaultBranding]);
    }

    /**
     * Update tenant subscription
     */
    public function updateSubscription(Tenant $tenant, string $plan, ?\DateTime $endsAt = null): bool
    {
        $tenant->update([
            'subscription_plan' => $plan,
            'subscription_status' => 'active',
            'subscription_ends_at' => $endsAt,
        ]);

        return true;
    }

    /**
     * Suspend tenant
     */
    public function suspendTenant(Tenant $tenant, string $reason = null): bool
    {
        $tenant->update([
            'is_active' => false,
            'suspension_reason' => $reason,
            'suspended_at' => now(),
        ]);

        return true;
    }

    /**
     * Activate tenant
     */
    public function activateTenant(Tenant $tenant): bool
    {
        $tenant->update([
            'is_active' => true,
            'suspension_reason' => null,
            'suspended_at' => null,
        ]);

        return true;
    }

    /**
     * Add custom domain to tenant
     */
    public function addDomain(Tenant $tenant, string $domain, bool $isPrimary = false): Domain
    {
        // If setting as primary, unset other primary domains
        if ($isPrimary) {
            $tenant->domains()->update(['is_primary' => false]);
        }

        return $tenant->domains()->create([
            'domain' => $domain,
            'is_primary' => $isPrimary,
            'is_active' => true,
        ]);
    }

    /**
     * Remove domain from tenant
     */
    public function removeDomain(Tenant $tenant, int $domainId): bool
    {
        $domain = $tenant->domains()->findOrFail($domainId);

        // Cannot remove primary domain if it's the only one
        if ($domain->is_primary && $tenant->domains()->count() === 1) {
            throw new \Exception('Cannot remove the only primary domain.');
        }

        return $domain->delete();
    }

    /**
     * Migrate tenant to new database
     */
    public function migrateTenant(Tenant $tenant): bool
    {
        // This would implement tenant database migration
        // For now, just run migrations on existing database
        $tenant->migrate();

        return true;
    }

    /**
     * Get tenant statistics
     */
    public function getTenantStats(Tenant $tenant): array
    {
        // Switch to tenant database context
        $originalConnection = config('database.default');
        config(['database.default' => 'tenant']);
        config(['database.connections.tenant.database' => $tenant->database]);

        try {
            $stats = [
                'total_bookings' => \App\Models\Tenant\Booking::count(),
                'total_customers' => \App\Models\Tenant\User::customers()->count(),
                'total_staff' => \App\Models\Tenant\User::staff()->count(),
                'total_services' => \App\Models\Tenant\Service::count(),
                'this_month_bookings' => \App\Models\Tenant\Booking::whereMonth('created_at', now()->month)->count(),
                'this_month_revenue' => \App\Models\Tenant\Booking::whereMonth('created_at', now()->month)
                    ->where('payment_status', 'paid')
                    ->sum('total_price'),
                'pending_bookings' => \App\Models\Tenant\Booking::where('status', 'pending')->count(),
                'today_bookings' => \App\Models\Tenant\Booking::whereDate('booking_date', today())->count(),
            ];
        } finally {
            // Restore original connection
            config(['database.default' => $originalConnection]);
        }

        return $stats;
    }

    /**
     * Export tenant data (GDPR compliance)
     */
    public function exportTenantData(Tenant $tenant): array
    {
        // Switch to tenant database
        $originalConnection = config('database.default');
        config(['database.default' => 'tenant']);
        config(['database.connections.tenant.database' => $tenant->database]);

        try {
            $data = [
                'tenant_info' => $tenant->toArray(),
                'users' => \App\Models\Tenant\User::all()->toArray(),
                'bookings' => \App\Models\Tenant\Booking::with(['customer', 'staff', 'services'])->get()->toArray(),
                'services' => \App\Models\Tenant\Service::all()->toArray(),
                'exported_at' => now()->toISOString(),
            ];
        } finally {
            config(['database.default' => $originalConnection]);
        }

        return $data;
    }

    /**
     * Switch to tenant database context.
     */
    public function switchToTenant(Tenant $tenant): void
    {
        $tenantConnection = config('tenancy.tenant_connection', 'tenant');

        config(["database.connections.{$tenantConnection}.database" => $tenant->database]);
        DB::setDefaultConnection($tenantConnection);

        // Make tenant available globally
        app()->instance('tenant', $tenant);
    }

    /**
     * Switch back to central database context.
     */
    public function switchToCentral(): void
    {
        $centralConnection = config('tenancy.central_connection', 'mysql');
        DB::setDefaultConnection($centralConnection);

        // Remove tenant from app context
        if (app()->bound('tenant')) {
            app()->forgetInstance('tenant');
        }
    }

    /**
     * Get tenant URL.
     */
    public function getTenantUrl(Tenant $tenant): string
    {
        $primaryDomain = $tenant->primaryDomain();

        if (!$primaryDomain) {
            return '';
        }

        $protocol = config('app.env') === 'production' ? 'https' : 'http';

        return "{$protocol}://{$primaryDomain->domain}";
    }

    /**
     * Check if tenant slug is available.
     */
    public function isSlugAvailable(string $slug): bool
    {
        return !Tenant::where('slug', $slug)->exists();
    }

    /**
     * Generate unique tenant slug.
     */
    public function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 1;

        while (!$this->isSlugAvailable($slug)) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Validate tenant subdomain.
     */
    public function validateSubdomain(string $subdomain): array
    {
        $errors = [];

        // Check length
        if (strlen($subdomain) < 2) {
            $errors[] = 'Subdomain must be at least 2 characters long.';
        }

        if (strlen($subdomain) > 63) {
            $errors[] = 'Subdomain cannot be longer than 63 characters.';
        }

        // Check format
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/i', $subdomain)) {
            $errors[] = 'Subdomain can only contain letters, numbers, and hyphens.';
        }

        // Check reserved words
        $reserved = [
            'www', 'mail', 'ftp', 'admin', 'root', 'api', 'app',
            'test', 'staging', 'dev', 'support', 'help', 'blog',
        ];

        if (in_array(strtolower($subdomain), $reserved)) {
            $errors[] = 'This subdomain is reserved and cannot be used.';
        }

        // Check availability
        if (!$this->isSlugAvailable($subdomain)) {
            $errors[] = 'This subdomain is already taken.';
        }

        return $errors;
    }

    /**
     * Clear tenant-related cache.
     */
    public function clearTenantCache(Tenant $tenant): void
    {
        $patterns = [
            "tenant.{$tenant->slug}",
            "tenant.slug.{$tenant->slug}",
        ];

        // Clear domain-related cache
        foreach ($tenant->domains as $domain) {
            $patterns[] = "tenant.{$domain->domain}";
            $patterns[] = "tenant.domain.{$domain->domain}";
        }

        foreach ($patterns as $pattern) {
            Cache::forget($pattern);
        }

        Log::debug('Cleared tenant cache', [
            'tenant_id' => $tenant->id,
            'cache_patterns' => $patterns,
        ]);
    }

    /**
     * Get tenant feature limits.
     */
    public function getFeatureLimits(Tenant $tenant): array
    {
        return [
            'max_users' => $tenant->max_users,
            'max_locations' => $tenant->max_locations,
            'max_services' => $tenant->max_services,
            'max_monthly_bookings' => $tenant->max_monthly_bookings,
            'storage_limit_mb' => match ($tenant->plan) {
                'basic' => 500,
                'premium' => 2000,
                'enterprise' => 10000,
                default => 100,
            },
        ];
    }

    /**
     * Check if tenant can use feature.
     */
    public function canUseFeature(Tenant $tenant, string $feature): bool
    {
        return $tenant->hasFeature($feature);
    }

    /**
     * Delete tenant and all associated data
     */
    public function deleteTenant(Tenant $tenant): bool
    {
        return DB::transaction(function () use ($tenant) {
            // Delete tenant database
            if ($tenant->database) {
                $this->deleteTenantDatabase($tenant);
            }

            // Delete tenant files
            $this->deleteTenantFiles($tenant);

            // Delete tenant record
            $tenant->delete();

            return true;
        });
    }

    /**
     * Delete tenant database
     */
    protected function deleteTenantDatabase(Tenant $tenant): void
    {
        $databaseName = $tenant->database;
        if ($databaseName) {
            DB::statement("DROP DATABASE IF EXISTS `{$databaseName}`");
        }
    }

    /**
     * Delete tenant files
     */
    protected function deleteTenantFiles(Tenant $tenant): void
    {
        $tenantPath = storage_path('app/tenant-uploads/' . $tenant->id);
        if (file_exists($tenantPath)) {
            $this->deleteDirectory($tenantPath);
        }
    }

    /**
     * Recursively delete directory
     */
    protected function deleteDirectory(string $path): void
    {
        if (is_dir($path)) {
            $files = array_diff(scandir($path), ['.', '..']);
            foreach ($files as $file) {
                $filePath = $path . DIRECTORY_SEPARATOR . $file;
                is_dir($filePath) ? $this->deleteDirectory($filePath) : unlink($filePath);
            }
            rmdir($path);
        }
    }
}