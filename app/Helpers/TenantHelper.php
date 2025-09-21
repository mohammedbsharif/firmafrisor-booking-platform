<?php

if (!function_exists('tenant')) {
    /**
     * Get the current tenant instance.
     */
    function tenant(): ?\App\Models\Central\Tenant
    {
        return app()->bound('tenant') ? app('tenant') : null;
    }
}

if (!function_exists('tenant_url')) {
    /**
     * Generate a URL for the current tenant.
     */
    function tenant_url(string $path = '/', array $parameters = []): string
    {
        $tenant = tenant();

        if (!$tenant) {
            return url($path, $parameters);
        }

        $primaryDomain = $tenant->primaryDomain();

        if (!$primaryDomain) {
            return url($path, $parameters);
        }

        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $baseUrl = "{$protocol}://{$primaryDomain->domain}";

        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/') .
               (!empty($parameters) ? '?' . http_build_query($parameters) : '');
    }
}

if (!function_exists('central_url')) {
    /**
     * Generate a URL for the central application.
     */
    function central_url(string $path = '/', array $parameters = []): string
    {
        $centralDomain = config('tenancy.central_domain', 'app.firmafrisor.dk');
        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $baseUrl = "{$protocol}://{$centralDomain}";

        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/') .
               (!empty($parameters) ? '?' . http_build_query($parameters) : '');
    }
}

if (!function_exists('is_tenant_context')) {
    /**
     * Check if the current request is in tenant context.
     */
    function is_tenant_context(): bool
    {
        return app()->bound('tenant') && tenant() !== null;
    }
}

if (!function_exists('is_central_context')) {
    /**
     * Check if the current request is in central context.
     */
    function is_central_context(): bool
    {
        return !is_tenant_context();
    }
}

if (!function_exists('tenant_route')) {
    /**
     * Generate a route URL for the current tenant.
     */
    function tenant_route(string $name, array $parameters = [], bool $absolute = true): string
    {
        if (!is_tenant_context()) {
            return route($name, $parameters, $absolute);
        }

        $tenant = tenant();
        $primaryDomain = $tenant?->primaryDomain();

        if (!$primaryDomain) {
            return route($name, $parameters, $absolute);
        }

        // Generate the route with custom domain
        $originalHost = request()->getHost();

        // Temporarily set the host to tenant domain
        config(['app.url' => "https://{$primaryDomain->domain}"]);

        $url = route($name, $parameters, $absolute);

        // Restore original config
        config(['app.url' => "https://{$originalHost}"]);

        return $url;
    }
}

if (!function_exists('central_route')) {
    /**
     * Generate a route URL for the central application.
     */
    function central_route(string $name, array $parameters = [], bool $absolute = true): string
    {
        $centralDomain = config('tenancy.central_domain', 'app.firmafrisor.dk');
        $protocol = config('app.env') === 'production' ? 'https' : 'http';

        // Temporarily set app URL to central domain
        $originalUrl = config('app.url');
        config(['app.url' => "{$protocol}://{$centralDomain}"]);

        $url = route($name, $parameters, $absolute);

        // Restore original URL
        config(['app.url' => $originalUrl]);

        return $url;
    }
}

if (!function_exists('tenant_asset')) {
    /**
     * Generate a tenant-specific asset URL.
     */
    function tenant_asset(string $path): string
    {
        $tenant = tenant();

        if (!$tenant) {
            return asset($path);
        }

        // Check if tenant has custom assets
        $tenantAssetPath = "tenant-assets/{$tenant->id}/{$path}";
        $fullPath = public_path($tenantAssetPath);

        if (file_exists($fullPath)) {
            return asset($tenantAssetPath);
        }

        // Fallback to default asset
        return asset($path);
    }
}

if (!function_exists('tenant_config')) {
    /**
     * Get tenant-specific configuration value.
     */
    function tenant_config(string $key, $default = null)
    {
        $tenant = tenant();

        if (!$tenant) {
            return config($key, $default);
        }

        // Check if tenant has custom configuration
        $tenantConfigKey = "tenant.{$key}";
        if (config()->has($tenantConfigKey)) {
            return config($tenantConfigKey, $default);
        }

        // Check tenant settings
        $settingValue = $tenant->getSetting($key);
        if ($settingValue !== null) {
            return $settingValue;
        }

        // Fallback to default config
        return config($key, $default);
    }
}

if (!function_exists('tenant_storage_path')) {
    /**
     * Get tenant-specific storage path.
     */
    function tenant_storage_path(string $path = ''): string
    {
        $tenant = tenant();

        if (!$tenant) {
            return storage_path($path);
        }

        $tenantPath = "app/tenant-uploads/{$tenant->id}";

        if ($path) {
            $tenantPath .= '/' . ltrim($path, '/');
        }

        return storage_path($tenantPath);
    }
}

if (!function_exists('tenant_cache_key')) {
    /**
     * Generate a tenant-specific cache key.
     */
    function tenant_cache_key(string $key): string
    {
        $tenant = tenant();

        if (!$tenant) {
            return $key;
        }

        return "tenant.{$tenant->id}.{$key}";
    }
}

if (!function_exists('tenant_feature')) {
    /**
     * Check if tenant has a specific feature enabled.
     */
    function tenant_feature(string $feature): bool
    {
        $tenant = tenant();

        if (!$tenant) {
            return false;
        }

        return $tenant->hasFeature($feature);
    }
}

if (!function_exists('tenant_setting')) {
    /**
     * Get a tenant setting value.
     */
    function tenant_setting(string $key, $default = null)
    {
        $tenant = tenant();

        if (!$tenant) {
            return $default;
        }

        return $tenant->getSetting($key, $default);
    }
}

if (!function_exists('tenant_branding')) {
    /**
     * Get a tenant branding value.
     */
    function tenant_branding(string $key, $default = null)
    {
        $tenant = tenant();

        if (!$tenant) {
            return $default;
        }

        return $tenant->getBranding($key, $default);
    }
}

if (!function_exists('subdomain_from_host')) {
    /**
     * Extract subdomain from host.
     */
    function subdomain_from_host(string $host): ?string
    {
        $domainSuffix = config('tenancy.domain_suffix', '.firmafrisor.dk');

        if (str_ends_with($host, $domainSuffix)) {
            return str_replace($domainSuffix, '', $host);
        }

        return null;
    }
}

if (!function_exists('is_valid_subdomain')) {
    /**
     * Check if subdomain is valid format.
     */
    function is_valid_subdomain(string $subdomain): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9-_]*[a-z0-9]$/i', $subdomain) &&
               strlen($subdomain) >= 2 &&
               strlen($subdomain) <= 63;
    }
}

if (!function_exists('generate_tenant_database_name')) {
    /**
     * Generate a unique database name for tenant.
     */
    function generate_tenant_database_name(string $slug): string
    {
        return 'tenant_' . $slug . '_' . \Illuminate\Support\Str::random(8);
    }
}

if (!function_exists('format_tenant_currency')) {
    /**
     * Format currency for tenant.
     */
    function format_tenant_currency(float $amount): string
    {
        $tenant = tenant();
        $currency = $tenant?->currency ?? 'DKK';

        return match ($currency) {
            'DKK' => number_format($amount, 2, ',', '.') . ' kr.',
            'EUR' => '€ ' . number_format($amount, 2, ',', '.'),
            'USD' => '$' . number_format($amount, 2, '.', ','),
            default => number_format($amount, 2) . ' ' . $currency,
        };
    }
}

if (!function_exists('tenant_timezone')) {
    /**
     * Get tenant timezone.
     */
    function tenant_timezone(): string
    {
        $tenant = tenant();

        return $tenant?->timezone ?? config('app.timezone', 'UTC');
    }
}

if (!function_exists('tenant_locale')) {
    /**
     * Get tenant locale.
     */
    function tenant_locale(): string
    {
        $tenant = tenant();

        return $tenant?->locale ?? config('app.locale', 'en');
    }
}

if (!function_exists('within_tenant_limits')) {
    /**
     * Check if action is within tenant limits.
     */
    function within_tenant_limits(string $resource, int $current = null): bool
    {
        $tenant = tenant();

        if (!$tenant) {
            return true;
        }

        $limits = [
            'users' => $tenant->max_users,
            'locations' => $tenant->max_locations,
            'services' => $tenant->max_services,
            'monthly_bookings' => $tenant->max_monthly_bookings,
        ];

        if (!isset($limits[$resource])) {
            return true;
        }

        $limit = $limits[$resource];

        if ($current === null) {
            // Get current count from database
            $current = match ($resource) {
                'users' => \App\Models\Tenant\User::count(),
                'locations' => \App\Models\Tenant\Location::count(),
                'services' => \App\Models\Tenant\Service::count(),
                'monthly_bookings' => $tenant->current_monthly_bookings,
                default => 0,
            };
        }

        return $current < $limit;
    }
}