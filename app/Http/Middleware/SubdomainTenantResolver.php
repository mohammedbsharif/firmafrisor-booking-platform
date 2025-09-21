<?php

namespace App\Http\Middleware;

use App\Models\Central\Domain;
use App\Models\Central\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class SubdomainTenantResolver
{
    /**
     * Handle an incoming request to resolve tenant from subdomain.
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
            return $this->handleInvalidTenant($request);
        }

        // Resolve tenant from subdomain
        $tenant = $this->resolveTenant($subdomain, $host);

        if (!$tenant) {
            return $this->handleInvalidTenant($request);
        }

        // Validate tenant status
        if (!$this->validateTenantStatus($tenant)) {
            return $this->handleInactiveTenant($request, $tenant);
        }

        // Store tenant in request for later use
        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('subdomain', $subdomain);

        // Make tenant available globally
        app()->instance('tenant', $tenant);

        // Update tenant's last activity
        $this->updateTenantActivity($tenant);

        return $next($request);
    }

    /**
     * Extract subdomain from host.
     */
    protected function extractSubdomain(string $host): ?string
    {
        $domainSuffix = config('tenancy.domain_suffix', '.firmafrisor.dk');

        // Remove the domain suffix to get the subdomain
        if (str_ends_with($host, $domainSuffix)) {
            $subdomain = str_replace($domainSuffix, '', $host);

            // Validate subdomain format
            if ($this->isValidSubdomain($subdomain)) {
                return $subdomain;
            }
        }

        return null;
    }

    /**
     * Validate subdomain format.
     */
    protected function isValidSubdomain(string $subdomain): bool
    {
        // Check if subdomain matches allowed pattern (alphanumeric, hyphens, underscores)
        return preg_match('/^[a-z0-9][a-z0-9-_]*[a-z0-9]$/i', $subdomain) &&
               strlen($subdomain) >= 2 &&
               strlen($subdomain) <= 63;
    }

    /**
     * Resolve tenant from subdomain or full host.
     */
    protected function resolveTenant(string $subdomain, string $host): ?Tenant
    {
        $cacheKey = "tenant.{$host}";

        return Cache::remember($cacheKey, 300, function () use ($subdomain, $host) {
            // First try to find by exact domain match
            $domain = Domain::where('domain', $host)
                          ->with('tenant')
                          ->first();

            if ($domain && $domain->tenant) {
                return $domain->tenant;
            }

            // Fallback to subdomain slug matching
            return Tenant::where('slug', $subdomain)
                        ->with('domains')
                        ->first();
        });
    }

    /**
     * Check if domain is exempt from tenant resolution.
     */
    protected function isExemptDomain(string $host): bool
    {
        $exemptDomains = config('tenancy.exempt_domains', []);

        return in_array($host, $exemptDomains) ||
               str_starts_with($host, 'www.') ||
               filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Validate tenant status and subscription.
     */
    protected function validateTenantStatus(Tenant $tenant): bool
    {
        // Check if tenant is soft deleted
        if ($tenant->trashed()) {
            return false;
        }

        // Check basic status
        if ($tenant->status === 'suspended') {
            return false;
        }

        // Allow trial and active tenants
        if (in_array($tenant->status, ['trial', 'active'])) {
            // Check if trial has expired
            if ($tenant->status === 'trial' && $tenant->isTrialExpired()) {
                return false;
            }

            // Check if subscription has expired
            if ($tenant->isSubscriptionExpired()) {
                return false;
            }

            return true;
        }

        return false;
    }

    /**
     * Handle requests for invalid/non-existent tenants.
     */
    protected function handleInvalidTenant(Request $request): Response
    {
        Log::warning('Invalid tenant access attempt', [
            'host' => $request->getHost(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Tenant not found',
                'message' => 'The requested business could not be found.',
            ], 404);
        }

        // Redirect to main site or show 404 page
        $centralDomain = config('tenancy.central_domain', 'app.firmafrisor.dk');

        if ($request->getHost() !== $centralDomain) {
            return redirect()->to("https://{$centralDomain}")->with('error',
                'Business not found. Please check the URL and try again.'
            );
        }

        abort(404, 'Business not found');
    }

    /**
     * Handle requests for inactive tenants.
     */
    protected function handleInactiveTenant(Request $request, Tenant $tenant): Response
    {
        Log::info('Inactive tenant access attempt', [
            'tenant_id' => $tenant->id,
            'tenant_slug' => $tenant->slug,
            'status' => $tenant->status,
            'host' => $request->getHost(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Service unavailable',
                'message' => $this->getInactiveMessage($tenant),
            ], 503);
        }

        // Show maintenance page with appropriate message
        return response()->view('tenant.inactive', [
            'tenant' => $tenant,
            'message' => $this->getInactiveMessage($tenant),
        ], 503);
    }

    /**
     * Get appropriate message for inactive tenant.
     */
    protected function getInactiveMessage(Tenant $tenant): string
    {
        if ($tenant->status === 'suspended') {
            return 'This business account has been temporarily suspended. Please contact support for assistance.';
        }

        if ($tenant->isTrialExpired()) {
            return 'The free trial for this business has expired. Please upgrade to continue using the service.';
        }

        if ($tenant->isSubscriptionExpired()) {
            return 'The subscription for this business has expired. Please renew to continue using the service.';
        }

        return 'This business is currently unavailable. Please try again later.';
    }

    /**
     * Update tenant's last activity timestamp.
     */
    protected function updateTenantActivity(Tenant $tenant): void
    {
        // Update activity in background to avoid blocking the request
        dispatch(function () use ($tenant) {
            try {
                $tenant->updateLastActivity();
            } catch (\Exception $e) {
                Log::warning('Failed to update tenant activity', [
                    'tenant_id' => $tenant->id,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }
}