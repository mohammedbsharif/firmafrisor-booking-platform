<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Central\Tenant;
use App\Models\Central\Domain;

class CentralDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create demo tenant
        $tenant = Tenant::create([
            'name' => 'Demo Salon',
            'slug' => 'demo-salon',
            'database' => 'tenant_demo_salon_' . \Illuminate\Support\Str::random(8),
            'email' => 'demo@firmafrisor.dk',
            'phone' => '+45 12 34 56 78',
            'business_type' => 'salon',
            'timezone' => 'Europe/Copenhagen',
            'currency' => 'DKK',
            'locale' => 'da_DK',
            'status' => 'trial',
            'plan' => 'basic',
            'monthly_price' => 299.00,
            'trial_ends_at' => now()->addDays(14),
            'max_users' => 5,
            'max_locations' => 1,
            'max_services' => 50,
            'max_monthly_bookings' => 1000,
            'features' => [
                'online_booking',
                'email_notifications',
                'basic_analytics',
                'customer_management',
            ],
            'settings' => [
                'booking_window_days' => 30,
                'cancellation_hours' => 24,
                'default_appointment_duration' => 60,
                'automatic_confirmations' => true,
                'send_reminders' => true,
                'reminder_hours' => [24, 2],
            ],
            'branding' => [
                'primary_color' => '#2563eb',
                'secondary_color' => '#64748b',
                'logo_url' => null,
                'custom_css' => null,
            ],
            'gdpr_accepted_at' => now(),
            'gdpr_settings' => [
                'data_retention_days' => 2555, // 7 years
                'anonymize_after_days' => 30,
                'consent_required' => true,
                'marketing_opt_in_required' => true,
            ],
        ]);

        // Create primary domain
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'demo-salon.firmafrisor.dk',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
        ]);

        // Record initial usage stats
        $tenant->recordUsage('users', 0);
        $tenant->recordUsage('bookings', 0);
        $tenant->recordUsage('customers', 0);
        $tenant->recordUsage('services', 0);
        $tenant->recordUsage('storage_mb', 0);

        $this->command->info('Central database seeded successfully!');
        $this->command->info("Demo tenant created with domain: {$tenant->primaryDomain()->domain}");
    }
}