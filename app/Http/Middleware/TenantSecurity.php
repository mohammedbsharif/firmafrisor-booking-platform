<?php

namespace App\Http\Middleware;

use App\Models\Central\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class TenantSecurity
{
    /**
     * Handle an incoming request for tenant security validation.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get('tenant');

        if (!$tenant instanceof Tenant) {
            return $next($request);
        }

        // Apply rate limiting per tenant
        $this->applyTenantRateLimit($request, $tenant);

        // Validate tenant-specific security rules
        $this->validateTenantAccess($request, $tenant);

        // Check feature limitations
        $this->checkFeatureLimitations($request, $tenant);

        // Apply tenant-specific security headers
        $response = $next($request);

        return $this->addSecurityHeaders($response, $tenant);
    }

    /**
     * Apply rate limiting per tenant.
     */
    protected function applyTenantRateLimit(Request $request, Tenant $tenant): void
    {
        $key = 'tenant.' . $tenant->id . '.' . $request->ip();

        // Different limits based on tenant plan
        $maxAttempts = $this->getRateLimitForTenant($tenant);
        $decayMinutes = 1;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            Log::warning('Rate limit exceeded for tenant', [
                'tenant_id' => $tenant->id,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            abort(429, 'Too many requests. Please slow down.');
        }

        RateLimiter::hit($key, $decayMinutes * 60);
    }

    /**
     * Get rate limit based on tenant plan.
     */
    protected function getRateLimitForTenant(Tenant $tenant): int
    {
        return match ($tenant->plan) {
            'basic' => 60,      // 60 requests per minute
            'premium' => 120,   // 120 requests per minute
            'enterprise' => 300, // 300 requests per minute
            default => 30,      // 30 requests per minute for trial
        };
    }

    /**
     * Validate tenant-specific access rules.
     */
    protected function validateTenantAccess(Request $request, Tenant $tenant): void
    {
        // Check if user is authenticated and belongs to this tenant
        if (Auth::check()) {
            $user = Auth::user();

            // For tenant routes, ensure user belongs to the tenant
            if (!$this->userBelongsToTenant($user, $tenant)) {
                Log::warning('User attempted to access wrong tenant', [
                    'user_id' => $user->id,
                    'user_email' => $user->email,
                    'tenant_id' => $tenant->id,
                    'tenant_slug' => $tenant->slug,
                ]);

                Auth::logout();

                if ($request->expectsJson()) {
                    abort(403, 'Access denied for this tenant.');
                }

                return redirect()
                    ->route('tenant.login')
                    ->with('error', 'Please log in with an account for this business.');
            }
        }

        // Check IP restrictions if configured
        $this->checkIpRestrictions($request, $tenant);

        // Check geographic restrictions if configured
        $this->checkGeographicRestrictions($request, $tenant);
    }

    /**
     * Check if user belongs to the current tenant.
     */
    protected function userBelongsToTenant($user, Tenant $tenant): bool
    {
        // For central users (super admin), allow access to all tenants
        if (method_exists($user, 'isCentralUser') && $user->isCentralUser()) {
            return true;
        }

        // For tenant users, check if they belong to this tenant
        if (property_exists($user, 'tenant_id')) {
            return $user->tenant_id === $tenant->id;
        }

        // If user doesn't have tenant_id, they shouldn't access tenant routes
        return false;
    }

    /**
     * Check IP restrictions for the tenant.
     */
    protected function checkIpRestrictions(Request $request, Tenant $tenant): void
    {
        $ipRestrictions = $tenant->getSetting('security.ip_restrictions', []);

        if (empty($ipRestrictions)) {
            return;
        }

        $clientIp = $request->ip();
        $isAllowed = false;

        foreach ($ipRestrictions as $restriction) {
            if ($this->ipMatches($clientIp, $restriction)) {
                $isAllowed = true;
                break;
            }
        }

        if (!$isAllowed) {
            Log::warning('IP restriction violation', [
                'tenant_id' => $tenant->id,
                'client_ip' => $clientIp,
                'allowed_ips' => $ipRestrictions,
            ]);

            abort(403, 'Access denied from your IP address.');
        }
    }

    /**
     * Check if IP matches restriction pattern.
     */
    protected function ipMatches(string $ip, string $pattern): bool
    {
        // Support CIDR notation
        if (str_contains($pattern, '/')) {
            return $this->ipInCidr($ip, $pattern);
        }

        // Support wildcard matching
        if (str_contains($pattern, '*')) {
            return fnmatch($pattern, $ip);
        }

        // Exact match
        return $ip === $pattern;
    }

    /**
     * Check if IP is in CIDR range.
     */
    protected function ipInCidr(string $ip, string $cidr): bool
    {
        [$network, $mask] = explode('/', $cidr, 2);

        return (ip2long($ip) & ~((1 << (32 - $mask)) - 1)) === ip2long($network);
    }

    /**
     * Check geographic restrictions.
     */
    protected function checkGeographicRestrictions(Request $request, Tenant $tenant): void
    {
        $geoRestrictions = $tenant->getSetting('security.geo_restrictions', []);

        if (empty($geoRestrictions)) {
            return;
        }

        // In a real implementation, you would use a GeoIP service
        // For now, we'll skip this check
        Log::debug('Geographic restrictions configured but not implemented', [
            'tenant_id' => $tenant->id,
            'restrictions' => $geoRestrictions,
        ]);
    }

    /**
     * Check feature limitations based on tenant plan.
     */
    protected function checkFeatureLimitations(Request $request, Tenant $tenant): void
    {
        // Check monthly booking limits
        if ($this->isBookingRequest($request) && $tenant->hasReachedBookingLimit()) {
            Log::warning('Tenant exceeded booking limit', [
                'tenant_id' => $tenant->id,
                'current_bookings' => $tenant->current_monthly_bookings,
                'max_bookings' => $tenant->max_monthly_bookings,
            ]);

            if ($request->expectsJson()) {
                abort(429, json_encode([
                    'error' => 'Booking limit exceeded',
                    'message' => 'Monthly booking limit has been reached for this business.',
                ]));
            }

            abort(429, 'Monthly booking limit has been reached.');
        }

        // Check storage limits for file uploads
        if ($this->isFileUploadRequest($request)) {
            $this->checkStorageLimits($request, $tenant);
        }
    }

    /**
     * Check if request is for creating a booking.
     */
    protected function isBookingRequest(Request $request): bool
    {
        return $request->isMethod('POST') &&
               (str_contains($request->path(), '/book') ||
                str_contains($request->path(), '/booking'));
    }

    /**
     * Check if request contains file uploads.
     */
    protected function isFileUploadRequest(Request $request): bool
    {
        return $request->hasFile('*') ||
               str_contains($request->header('Content-Type', ''), 'multipart/form-data');
    }

    /**
     * Check storage limits for tenant.
     */
    protected function checkStorageLimits(Request $request, Tenant $tenant): void
    {
        $maxStorageMb = $this->getStorageLimitForTenant($tenant);
        $currentStorageMb = $tenant->storage_used_mb;

        // Estimate upload size
        $uploadSizeMb = $this->estimateUploadSize($request);

        if (($currentStorageMb + $uploadSizeMb) > $maxStorageMb) {
            Log::warning('Storage limit would be exceeded', [
                'tenant_id' => $tenant->id,
                'current_storage' => $currentStorageMb,
                'upload_size' => $uploadSizeMb,
                'max_storage' => $maxStorageMb,
            ]);

            abort(413, 'Upload would exceed storage limit for this business.');
        }
    }

    /**
     * Get storage limit based on tenant plan.
     */
    protected function getStorageLimitForTenant(Tenant $tenant): float
    {
        return match ($tenant->plan) {
            'basic' => 500,         // 500 MB
            'premium' => 2000,      // 2 GB
            'enterprise' => 10000,  // 10 GB
            default => 100,         // 100 MB for trial
        };
    }

    /**
     * Estimate upload size from request.
     */
    protected function estimateUploadSize(Request $request): float
    {
        $totalSize = 0;

        foreach ($request->allFiles() as $files) {
            if (!is_array($files)) {
                $files = [$files];
            }

            foreach ($files as $file) {
                $totalSize += $file->getSize();
            }
        }

        return $totalSize / (1024 * 1024); // Convert to MB
    }

    /**
     * Add security headers to response.
     */
    protected function addSecurityHeaders(Response $response, Tenant $tenant): Response
    {
        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'X-XSS-Protection' => '1; mode=block',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Tenant-ID' => $tenant->slug,
        ];

        // Add CSP header if configured
        $csp = $tenant->getSetting('security.content_security_policy');
        if ($csp) {
            $headers['Content-Security-Policy'] = $csp;
        }

        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }

        return $response;
    }
}