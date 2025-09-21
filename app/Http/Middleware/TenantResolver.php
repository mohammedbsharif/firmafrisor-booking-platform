<?php

namespace App\Http\Middleware;

use App\Models\Central\Tenant;
use App\Models\Central\Domain;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Stancl\Tenancy\Middleware\InitializeTenancy;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedException;

class TenantResolver
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();

        // Skip tenant resolution for exempt domains
        if ($this->isExemptDomain($host)) {
            return $next($request);
        }

        // Extract subdomain
        $subdomain = $this->extractSubdomain($host);

        if (!$subdomain) {
            throw new TenantCouldNotBeIdentifiedException();
        }

        // Find tenant by subdomain
        $domain = Domain::where('domain', $subdomain . config('tenancy.domain_suffix'))
            ->with('tenant')
            ->first();

        if (!$domain || !$domain->tenant) {
            throw new TenantCouldNotBeIdentifiedException();
        }

        $tenant = $domain->tenant;

        // Check if tenant is active
        if (!$tenant->is_active) {
            return response()->view('errors.tenant-suspended', [], 503);
        }

        // Initialize tenant context
        $this->initializeTenant($tenant);

        // Store tenant in request for later use
        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }

    /**
     * Check if domain is exempt from tenant resolution
     */
    private function isExemptDomain(string $host): bool
    {
        $exemptDomains = config('tenancy.exempt_domains', []);

        return in_array($host, $exemptDomains) ||
               str_contains($host, 'localhost') ||
               str_contains($host, '127.0.0.1') ||
               str_contains($host, '192.168.');
    }

    /**
     * Extract subdomain from host
     */
    private function extractSubdomain(string $host): ?string
    {
        $domainSuffix = config('tenancy.domain_suffix');

        if (!str_ends_with($host, $domainSuffix)) {
            return null;
        }

        return str_replace($domainSuffix, '', $host);
    }

    /**
     * Initialize tenant database connection and context
     */
    private function initializeTenant(Tenant $tenant): void
    {
        // Set tenant database connection
        Config::set('database.connections.tenant.database', $tenant->database);

        // Purge tenant connection to force reconnection
        DB::purge('tenant');

        // Set default connection to tenant
        Config::set('database.default', 'tenant');

        // Update file storage path for tenant
        $tenantStoragePath = storage_path('app/tenant-uploads/' . $tenant->id);
        Config::set('filesystems.disks.tenant.root', $tenantStoragePath);

        // Ensure tenant storage directory exists
        if (!file_exists($tenantStoragePath)) {
            mkdir($tenantStoragePath, 0755, true);
        }

        // Set tenant-specific cache prefix
        $cachePrefix = 'tenant_' . $tenant->id . '_';
        Config::set('cache.prefix', $cachePrefix);

        // Store current tenant globally
        app()->instance('tenant', $tenant);
    }
}