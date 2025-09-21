<?php

namespace App\Http\Middleware;

use App\Models\Central\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class DatabaseSwitcher
{
    /**
     * Handle an incoming request to switch database context.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get('tenant');

        if (!$tenant instanceof Tenant) {
            return $next($request);
        }

        // Switch to tenant database
        $this->switchToTenantDatabase($tenant);

        // Execute the request
        $response = $next($request);

        // Optionally switch back to central database after request
        // (Laravel will handle connection cleanup automatically)

        return $response;
    }

    /**
     * Switch database connection to tenant database.
     */
    protected function switchToTenantDatabase(Tenant $tenant): void
    {
        try {
            $tenantConnection = config('tenancy.tenant_connection', 'tenant');

            // Configure tenant database connection
            Config::set("database.connections.{$tenantConnection}.database", $tenant->database);

            // Set default database connection to tenant
            DB::setDefaultConnection($tenantConnection);

            // Verify connection works
            $this->verifyTenantConnection($tenant);

            Log::debug('Switched to tenant database', [
                'tenant_id' => $tenant->id,
                'database' => $tenant->database,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to switch to tenant database', [
                'tenant_id' => $tenant->id,
                'database' => $tenant->database,
                'error' => $e->getMessage(),
            ]);

            // If database switching fails, we should not continue
            throw new \RuntimeException(
                'Unable to access tenant database. Please try again later.',
                503,
                $e
            );
        }
    }

    /**
     * Verify tenant database connection is working.
     */
    protected function verifyTenantConnection(Tenant $tenant): void
    {
        $tenantConnection = config('tenancy.tenant_connection', 'tenant');

        try {
            // Simple query to verify connection
            DB::connection($tenantConnection)->getPdo();

            // Check if tenant database has required tables
            $this->verifyTenantSchema($tenantConnection);

        } catch (\Exception $e) {
            Log::error('Tenant database connection verification failed', [
                'tenant_id' => $tenant->id,
                'database' => $tenant->database,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                'Tenant database is not accessible or properly configured.',
                503,
                $e
            );
        }
    }

    /**
     * Verify tenant database has required schema.
     */
    protected function verifyTenantSchema(string $connection): void
    {
        $requiredTables = [
            'users',
            'bookings',
            'services',
            'locations',
        ];

        $existingTables = collect(DB::connection($connection)
            ->select("SHOW TABLES"))
            ->map(function ($table) {
                return array_values((array) $table)[0];
            })
            ->toArray();

        foreach ($requiredTables as $table) {
            if (!in_array($table, $existingTables)) {
                Log::warning('Missing required table in tenant database', [
                    'table' => $table,
                    'existing_tables' => $existingTables,
                ]);

                throw new \RuntimeException(
                    'Tenant database schema is incomplete. Please contact support.',
                    503
                );
            }
        }
    }

    /**
     * Handle database switching errors.
     */
    protected function handleDatabaseError(\Exception $e, Request $request): Response
    {
        Log::error('Database switching error', [
            'error' => $e->getMessage(),
            'host' => $request->getHost(),
            'url' => $request->fullUrl(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Service temporarily unavailable',
                'message' => 'Database connection error. Please try again later.',
            ], 503);
        }

        return response()->view('errors.503', [
            'message' => 'Service temporarily unavailable. Please try again later.',
        ], 503);
    }
}