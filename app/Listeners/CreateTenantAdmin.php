<?php

namespace App\Listeners;

use App\Models\Central\Tenant;
use Illuminate\Support\Facades\Log;
use Stancl\Tenancy\Events\TenantCreated;

class CreateTenantAdmin
{
    /**
     * Handle the event.
     */
    public function handle(TenantCreated $event): void
    {
        $tenant = $event->tenant;

        try {
            // Switch to tenant database
            $tenant->run(function () use ($tenant) {
                // Create default admin user if not exists
                $adminExists = \App\Models\Tenant\User::where('email', $tenant->email)->exists();

                if (!$adminExists) {
                    $admin = \App\Models\Tenant\User::create([
                        'name' => 'Administrator',
                        'email' => $tenant->email,
                        'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)),
                        'email_verified_at' => now(),
                        'is_active' => true,
                    ]);

                    // Assign admin role
                    $admin->assignRole('admin');

                    Log::info('Created tenant admin user', [
                        'tenant_id' => $tenant->id,
                        'admin_email' => $admin->email,
                    ]);
                }
            });

        } catch (\Exception $e) {
            Log::error('Failed to create tenant admin', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}