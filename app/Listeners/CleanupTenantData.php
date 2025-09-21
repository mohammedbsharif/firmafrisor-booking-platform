<?php

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantDeleted;

class CleanupTenantData
{
    /**
     * Handle the event.
     */
    public function handle(TenantDeleted $event): void
    {
        $tenant = $event->tenant;

        try {
            // Clean up tenant files
            $this->cleanupTenantFiles($tenant);

            // Clear tenant cache
            $this->clearTenantCache($tenant);

            // Log the cleanup
            Log::info('Tenant data cleanup completed', [
                'tenant_id' => $tenant->id,
                'tenant_slug' => $tenant->slug,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to cleanup tenant data', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Clean up tenant-specific files.
     */
    protected function cleanupTenantFiles($tenant): void
    {
        $tenantStoragePath = "tenant-uploads/{$tenant->id}";

        if (Storage::disk('public')->exists($tenantStoragePath)) {
            Storage::disk('public')->deleteDirectory($tenantStoragePath);
            Log::info('Deleted tenant storage directory', [
                'tenant_id' => $tenant->id,
                'path' => $tenantStoragePath,
            ]);
        }

        // Clean up tenant-specific logs if they exist
        $logPath = storage_path("logs/tenant-{$tenant->id}.log");
        if (file_exists($logPath)) {
            unlink($logPath);
            Log::info('Deleted tenant log file', [
                'tenant_id' => $tenant->id,
                'path' => $logPath,
            ]);
        }
    }

    /**
     * Clear tenant-related cache entries.
     */
    protected function clearTenantCache($tenant): void
    {
        $cacheKeys = [
            "tenant.{$tenant->id}",
            "tenant.slug.{$tenant->slug}",
        ];

        // Add domain-related cache keys
        foreach ($tenant->domains as $domain) {
            $cacheKeys[] = "tenant.{$domain->domain}";
            $cacheKeys[] = "tenant.domain.{$domain->domain}";
        }

        foreach ($cacheKeys as $key) {
            \Illuminate\Support\Facades\Cache::forget($key);
        }

        Log::info('Cleared tenant cache entries', [
            'tenant_id' => $tenant->id,
            'cache_keys' => $cacheKeys,
        ]);
    }
}