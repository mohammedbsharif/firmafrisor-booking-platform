<?php

namespace App\Listeners;

use App\Models\Central\Tenant;
use Illuminate\Support\Facades\Log;
use Stancl\Tenancy\Events\DatabaseCreated;

class SetupTenantDefaults
{
    /**
     * Handle the event.
     */
    public function handle(DatabaseCreated $event): void
    {
        $tenant = $event->tenant;

        try {
            // Switch to tenant database and setup defaults
            $tenant->run(function () use ($tenant) {
                $this->createDefaultRoles();
                $this->createDefaultServices($tenant);
                $this->createDefaultLocation($tenant);
                $this->seedPermissions();
            });

            Log::info('Setup tenant defaults completed', [
                'tenant_id' => $tenant->id,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to setup tenant defaults', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Create default roles for tenant.
     */
    protected function createDefaultRoles(): void
    {
        $roles = [
            'admin' => 'Administrator with full access',
            'manager' => 'Manager with business management access',
            'staff' => 'Staff member with limited access',
            'customer' => 'Customer with booking access',
        ];

        foreach ($roles as $name => $description) {
            \Spatie\Permission\Models\Role::firstOrCreate(
                ['name' => $name],
                ['description' => $description]
            );
        }
    }

    /**
     * Create default services for tenant.
     */
    protected function createDefaultServices(Tenant $tenant): void
    {
        $defaultServices = [
            [
                'name' => 'Klipning',
                'description' => 'Standard hårklipning',
                'duration' => 60,
                'price' => 300.00,
                'is_active' => true,
                'category' => 'hair',
            ],
            [
                'name' => 'Vask og Føn',
                'description' => 'Vask og føntørring af hår',
                'duration' => 45,
                'price' => 200.00,
                'is_active' => true,
                'category' => 'hair',
            ],
            [
                'name' => 'Farve',
                'description' => 'Hårfarvning',
                'duration' => 120,
                'price' => 600.00,
                'is_active' => true,
                'category' => 'hair',
            ],
        ];

        foreach ($defaultServices as $serviceData) {
            \App\Models\Tenant\Service::create($serviceData);
        }
    }

    /**
     * Create default location for tenant.
     */
    protected function createDefaultLocation(Tenant $tenant): void
    {
        \App\Models\Tenant\Location::create([
            'name' => $tenant->name,
            'address' => '',
            'city' => '',
            'postal_code' => '',
            'country' => 'DK',
            'phone' => $tenant->phone,
            'email' => $tenant->email,
            'is_primary' => true,
            'is_active' => true,
            'timezone' => $tenant->timezone ?? 'Europe/Copenhagen',
        ]);
    }

    /**
     * Seed default permissions.
     */
    protected function seedPermissions(): void
    {
        $permissions = [
            // Booking permissions
            'bookings.view',
            'bookings.create',
            'bookings.update',
            'bookings.delete',
            'bookings.manage',

            // Customer permissions
            'customers.view',
            'customers.create',
            'customers.update',
            'customers.delete',

            // Service permissions
            'services.view',
            'services.create',
            'services.update',
            'services.delete',

            // Staff permissions
            'staff.view',
            'staff.create',
            'staff.update',
            'staff.delete',

            // Location permissions
            'locations.view',
            'locations.create',
            'locations.update',
            'locations.delete',

            // Report permissions
            'reports.view',
            'reports.export',

            // Settings permissions
            'settings.view',
            'settings.update',

            // Admin permissions
            'admin.access',
            'admin.users',
            'admin.roles',
            'admin.permissions',
        ];

        foreach ($permissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permission]);
        }

        // Assign permissions to roles
        $this->assignRolePermissions();
    }

    /**
     * Assign permissions to roles.
     */
    protected function assignRolePermissions(): void
    {
        // Admin gets all permissions
        $adminRole = \Spatie\Permission\Models\Role::findByName('admin');
        $adminRole->givePermissionTo(\Spatie\Permission\Models\Permission::all());

        // Manager permissions
        $managerRole = \Spatie\Permission\Models\Role::findByName('manager');
        $managerPermissions = [
            'bookings.view', 'bookings.create', 'bookings.update', 'bookings.manage',
            'customers.view', 'customers.create', 'customers.update',
            'services.view', 'services.create', 'services.update',
            'staff.view', 'staff.create', 'staff.update',
            'reports.view', 'reports.export',
            'settings.view',
        ];
        $managerRole->givePermissionTo($managerPermissions);

        // Staff permissions
        $staffRole = \Spatie\Permission\Models\Role::findByName('staff');
        $staffPermissions = [
            'bookings.view', 'bookings.update',
            'customers.view',
            'services.view',
        ];
        $staffRole->givePermissionTo($staffPermissions);

        // Customer permissions
        $customerRole = \Spatie\Permission\Models\Role::findByName('customer');
        $customerPermissions = [
            'bookings.view', 'bookings.create',
        ];
        $customerRole->givePermissionTo($customerPermissions);
    }
}