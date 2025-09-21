<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Events\DatabaseCreated;
use Stancl\Tenancy\Events\DatabaseDeleted;
use App\Listeners\CreateTenantAdmin;
use App\Listeners\SetupTenantDefaults;
use App\Listeners\CleanupTenantData;

class TenancyServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Register tenant event listeners
        $this->registerEventListeners();

        // Register tenant-specific configurations
        $this->registerTenantConfigurations();
    }

    /**
     * Register event listeners for tenant lifecycle
     */
    private function registerEventListeners(): void
    {
        // When a new tenant is created
        \Illuminate\Support\Facades\Event::listen(
            TenantCreated::class,
            [CreateTenantAdmin::class, 'handle']
        );

        \Illuminate\Support\Facades\Event::listen(
            DatabaseCreated::class,
            [SetupTenantDefaults::class, 'handle']
        );

        // When a tenant is deleted
        \Illuminate\Support\Facades\Event::listen(
            TenantDeleted::class,
            [CleanupTenantData::class, 'handle']
        );
    }

    /**
     * Register tenant-specific configurations
     */
    private function registerTenantConfigurations(): void
    {
        // Configure tenant-specific settings
        $this->app->booted(function () {
            if (app()->bound('tenant')) {
                $tenant = app('tenant');

                // Set tenant-specific mail configuration
                $this->configureTenantMail($tenant);

                // Set tenant-specific file storage
                $this->configureTenantStorage($tenant);

                // Set tenant-specific branding
                $this->configureTenantBranding($tenant);
            }
        });
    }

    /**
     * Configure tenant-specific mail settings
     */
    private function configureTenantMail($tenant): void
    {
        $mailConfig = $tenant->getSetting('mail', []);

        if (!empty($mailConfig)) {
            config([
                'mail.from.address' => $mailConfig['from_address'] ?? config('mail.from.address'),
                'mail.from.name' => $mailConfig['from_name'] ?? $tenant->name,
            ]);
        }
    }

    /**
     * Configure tenant-specific storage
     */
    private function configureTenantStorage($tenant): void
    {
        $storagePath = storage_path('app/tenant-uploads/' . $tenant->id);

        config([
            'filesystems.disks.tenant.root' => $storagePath,
            'filesystems.disks.tenant.url' => url('/storage/tenant/' . $tenant->id),
        ]);

        // Ensure tenant storage directory exists
        if (!file_exists($storagePath)) {
            mkdir($storagePath, 0755, true);
        }
    }

    /**
     * Configure tenant-specific branding
     */
    private function configureTenantBranding($tenant): void
    {
        $branding = $tenant->branding ?? [];

        // Set view variables for branding
        view()->share('tenantBranding', [
            'logo' => $branding['logo'] ?? null,
            'primary_color' => $branding['primary_color'] ?? '#3B82F6',
            'secondary_color' => $branding['secondary_color'] ?? '#6B7280',
            'font_family' => $branding['font_family'] ?? 'Inter',
            'custom_css' => $branding['custom_css'] ?? '',
        ]);
    }
}