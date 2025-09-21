<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Services\TenantService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TenantCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'tenant:manage
                            {action : The action to perform (list|create|delete|migrate|clear-cache)}
                            {--tenant= : Tenant slug for specific operations}
                            {--name= : Tenant name for creation}
                            {--email= : Tenant email for creation}
                            {--phone= : Tenant phone for creation}
                            {--plan=trial : Tenant plan for creation}
                            {--force : Force destructive operations}';

    /**
     * The console command description.
     */
    protected $description = 'Manage tenants (list, create, delete, migrate, clear cache)';

    /**
     * Execute the console command.
     */
    public function handle(TenantService $tenantService): int
    {
        $action = $this->argument('action');

        return match ($action) {
            'list' => $this->listTenants(),
            'create' => $this->createTenant($tenantService),
            'delete' => $this->deleteTenant($tenantService),
            'migrate' => $this->migrateTenant(),
            'clear-cache' => $this->clearCache($tenantService),
            'stats' => $this->showStats($tenantService),
            'verify' => $this->verifyTenant($tenantService),
            default => $this->error("Unknown action: {$action}"),
        };
    }

    /**
     * List all tenants.
     */
    protected function listTenants(): int
    {
        $tenants = Tenant::with('domains')->get();

        if ($tenants->isEmpty()) {
            $this->info('No tenants found.');
            return 0;
        }

        $headers = ['ID', 'Name', 'Slug', 'Status', 'Plan', 'Domain', 'Created'];
        $rows = [];

        foreach ($tenants as $tenant) {
            $primaryDomain = $tenant->primaryDomain();
            $rows[] = [
                $tenant->id,
                $tenant->name,
                $tenant->slug,
                $tenant->status,
                $tenant->plan,
                $primaryDomain?->domain ?? 'No domain',
                $tenant->created_at->format('Y-m-d H:i'),
            ];
        }

        $this->table($headers, $rows);

        $this->info("Total tenants: {$tenants->count()}");

        return 0;
    }

    /**
     * Create a new tenant.
     */
    protected function createTenant(TenantService $tenantService): int
    {
        $name = $this->option('name') ?: $this->ask('Tenant name');
        $email = $this->option('email') ?: $this->ask('Tenant email');
        $phone = $this->option('phone') ?: $this->ask('Tenant phone (optional)');
        $plan = $this->option('plan') ?: 'trial';

        if (!$name || !$email) {
            $this->error('Name and email are required.');
            return 1;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');
            return 1;
        }

        try {
            $slug = $tenantService->generateUniqueSlug($name);

            $this->info("Creating tenant: {$name}");
            $this->info("Slug: {$slug}");
            $this->info("Email: {$email}");
            $this->info("Plan: {$plan}");

            if (!$this->confirm('Continue with tenant creation?')) {
                $this->info('Tenant creation cancelled.');
                return 0;
            }

            $tenant = $tenantService->createTenant([
                'name' => $name,
                'slug' => $slug,
                'email' => $email,
                'phone' => $phone,
                'plan' => $plan,
            ]);

            $this->info("Tenant created successfully!");
            $this->info("ID: {$tenant->id}");
            $this->info("URL: {$tenantService->getTenantUrl($tenant)}");

        } catch (\Exception $e) {
            $this->error("Failed to create tenant: {$e->getMessage()}");
            return 1;
        }

        return 0;
    }

    /**
     * Delete a tenant.
     */
    protected function deleteTenant(TenantService $tenantService): int
    {
        $tenantSlug = $this->option('tenant') ?: $this->ask('Tenant slug to delete');

        if (!$tenantSlug) {
            $this->error('Tenant slug is required.');
            return 1;
        }

        $tenant = $tenantService->findBySlug($tenantSlug);

        if (!$tenant) {
            $this->error("Tenant not found: {$tenantSlug}");
            return 1;
        }

        $this->warn("This will permanently delete tenant: {$tenant->name}");
        $this->warn("Database: {$tenant->database}");
        $this->warn("All data will be lost!");

        if (!$this->option('force') && !$this->confirm('Are you sure you want to delete this tenant?')) {
            $this->info('Tenant deletion cancelled.');
            return 0;
        }

        try {
            $tenantService->deleteTenant($tenant);
            $this->info("Tenant deleted successfully: {$tenant->name}");

        } catch (\Exception $e) {
            $this->error("Failed to delete tenant: {$e->getMessage()}");
            return 1;
        }

        return 0;
    }

    /**
     * Migrate tenant database.
     */
    protected function migrateTenant(): int
    {
        $tenantSlug = $this->option('tenant');

        if ($tenantSlug) {
            $tenant = Tenant::where('slug', $tenantSlug)->first();

            if (!$tenant) {
                $this->error("Tenant not found: {$tenantSlug}");
                return 1;
            }

            $this->info("Running migrations for tenant: {$tenant->name}");
            $tenant->migrate();
            $this->info("Migrations completed for: {$tenant->name}");

        } else {
            $this->info('Running migrations for all tenants...');
            $tenants = Tenant::all();

            foreach ($tenants as $tenant) {
                $this->info("Migrating: {$tenant->name}");
                $tenant->migrate();
            }

            $this->info("Migrations completed for {$tenants->count()} tenants.");
        }

        return 0;
    }

    /**
     * Clear tenant cache.
     */
    protected function clearCache(TenantService $tenantService): int
    {
        $tenantSlug = $this->option('tenant');

        if ($tenantSlug) {
            $tenant = $tenantService->findBySlug($tenantSlug);

            if (!$tenant) {
                $this->error("Tenant not found: {$tenantSlug}");
                return 1;
            }

            $tenantService->clearTenantCache($tenant);
            $this->info("Cache cleared for tenant: {$tenant->name}");

        } else {
            // Clear all tenant cache
            $this->info('Clearing all tenant cache...');

            $keys = Cache::get('tenant_cache_keys', []);
            foreach ($keys as $key) {
                Cache::forget($key);
            }

            // Clear known patterns
            $patterns = ['tenant.*', 'tenant.slug.*', 'tenant.domain.*'];
            foreach ($patterns as $pattern) {
                Cache::forget($pattern);
            }

            $this->info('All tenant cache cleared.');
        }

        return 0;
    }

    /**
     * Show tenant statistics.
     */
    protected function showStats(TenantService $tenantService): int
    {
        $tenantSlug = $this->option('tenant');

        if (!$tenantSlug) {
            // Show overall stats
            $totalTenants = Tenant::count();
            $activeTenants = Tenant::where('status', 'active')->count();
            $trialTenants = Tenant::where('status', 'trial')->count();
            $suspendedTenants = Tenant::where('status', 'suspended')->count();

            $this->info('=== Overall Statistics ===');
            $this->info("Total tenants: {$totalTenants}");
            $this->info("Active tenants: {$activeTenants}");
            $this->info("Trial tenants: {$trialTenants}");
            $this->info("Suspended tenants: {$suspendedTenants}");

            return 0;
        }

        $tenant = $tenantService->findBySlug($tenantSlug);

        if (!$tenant) {
            $this->error("Tenant not found: {$tenantSlug}");
            return 1;
        }

        try {
            $stats = $tenantService->getStats($tenant);

            $this->info("=== Statistics for {$tenant->name} ===");
            $this->info("Total bookings: {$stats['total_bookings']}");
            $this->info("Active users: {$stats['active_users']}");
            $this->info("Total services: {$stats['total_services']}");
            $this->info("This month bookings: {$stats['monthly_bookings']}");
            $this->info("This month revenue: {$stats['revenue_this_month']} {$tenant->currency}");

        } catch (\Exception $e) {
            $this->error("Failed to get stats: {$e->getMessage()}");
            return 1;
        }

        return 0;
    }

    /**
     * Verify tenant setup.
     */
    protected function verifyTenant(TenantService $tenantService): int
    {
        $tenantSlug = $this->option('tenant') ?: $this->ask('Tenant slug to verify');

        if (!$tenantSlug) {
            $this->error('Tenant slug is required.');
            return 1;
        }

        $tenant = $tenantService->findBySlug($tenantSlug);

        if (!$tenant) {
            $this->error("Tenant not found: {$tenantSlug}");
            return 1;
        }

        $this->info("Verifying tenant: {$tenant->name}");

        // Check database connectivity
        try {
            $tenantService->switchToTenant($tenant);
            DB::connection()->getPdo();
            $this->info('✓ Database connection working');
        } catch (\Exception $e) {
            $this->error("✗ Database connection failed: {$e->getMessage()}");
            return 1;
        }

        // Check required tables
        $requiredTables = ['users', 'bookings', 'services', 'locations'];
        $missingTables = [];

        foreach ($requiredTables as $table) {
            if (!DB::getSchemaBuilder()->hasTable($table)) {
                $missingTables[] = $table;
            }
        }

        if (empty($missingTables)) {
            $this->info('✓ All required tables exist');
        } else {
            $this->error('✗ Missing tables: ' . implode(', ', $missingTables));
        }

        // Switch back to central
        $tenantService->switchToCentral();

        // Check domain configuration
        $primaryDomain = $tenant->primaryDomain();
        if ($primaryDomain) {
            $this->info("✓ Primary domain: {$primaryDomain->domain}");
        } else {
            $this->error('✗ No primary domain configured');
        }

        $this->info('Tenant verification completed.');

        return 0;
    }
}