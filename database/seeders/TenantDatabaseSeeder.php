<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\Tenant\User;
use App\Models\Tenant\Location;
use App\Models\Tenant\Service;
use App\Models\Tenant\Customer;
use App\Models\Tenant\AvailabilityRule;
use App\Models\Tenant\Booking;

class TenantDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create admin user
        $admin = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@demo-salon.dk',
            'password' => Hash::make('password'),
            'phone' => '+45 12 34 56 78',
            'role' => 'admin',
            'employee_id' => 'EMP001',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Create staff members
        $staff1 = User::create([
            'first_name' => 'Anna',
            'last_name' => 'Nielsen',
            'email' => 'anna@demo-salon.dk',
            'password' => Hash::make('password'),
            'phone' => '+45 11 22 33 44',
            'role' => 'staff',
            'employee_id' => 'EMP002',
            'hourly_rate' => 350.00,
            'commission_rates' => [
                'hair_cut' => 15,
                'hair_color' => 20,
                'styling' => 12,
            ],
            'hire_date' => now()->subMonths(6),
            'is_active' => true,
            'working_hours' => [
                1 => ['start' => '09:00', 'end' => '17:00'], // Monday
                2 => ['start' => '09:00', 'end' => '17:00'], // Tuesday
                3 => ['start' => '09:00', 'end' => '17:00'], // Wednesday
                4 => ['start' => '09:00', 'end' => '19:00'], // Thursday
                5 => ['start' => '09:00', 'end' => '17:00'], // Friday
                6 => ['start' => '09:00', 'end' => '15:00'], // Saturday
            ],
            'service_specialties' => [1, 2, 3], // Will be set after services are created
            'email_verified_at' => now(),
        ]);

        $staff2 = User::create([
            'first_name' => 'Marie',
            'last_name' => 'Larsen',
            'email' => 'marie@demo-salon.dk',
            'password' => Hash::make('password'),
            'phone' => '+45 55 66 77 88',
            'role' => 'staff',
            'employee_id' => 'EMP003',
            'hourly_rate' => 320.00,
            'commission_rates' => [
                'hair_cut' => 15,
                'styling' => 12,
                'treatment' => 18,
            ],
            'hire_date' => now()->subMonths(3),
            'is_active' => true,
            'working_hours' => [
                1 => ['start' => '10:00', 'end' => '18:00'], // Monday
                2 => ['start' => '10:00', 'end' => '18:00'], // Tuesday
                3 => ['start' => '10:00', 'end' => '18:00'], // Wednesday
                4 => ['start' => '10:00', 'end' => '18:00'], // Thursday
                5 => ['start' => '10:00', 'end' => '18:00'], // Friday
            ],
            'service_specialties' => [1, 4, 5],
            'email_verified_at' => now(),
        ]);

        // Create main location
        $location = Location::create([
            'name' => 'Demo Salon - Hovedlokation',
            'description' => 'Vores smukke hovedsalon i centrum af København',
            'is_active' => true,
            'address_line_1' => 'Strøget 123',
            'city' => 'København',
            'postal_code' => '1000',
            'country' => 'DK',
            'phone' => '+45 12 34 56 78',
            'email' => 'info@demo-salon.dk',
            'latitude' => 55.6761,
            'longitude' => 12.5683,
            'operating_hours' => [
                1 => ['start' => '09:00', 'end' => '18:00'], // Monday
                2 => ['start' => '09:00', 'end' => '18:00'], // Tuesday
                3 => ['start' => '09:00', 'end' => '18:00'], // Wednesday
                4 => ['start' => '09:00', 'end' => '19:00'], // Thursday
                5 => ['start' => '09:00', 'end' => '18:00'], // Friday
                6 => ['start' => '09:00', 'end' => '16:00'], // Saturday
            ],
            'capacity' => 4,
            'advance_booking_days' => 30,
            'amenities' => [
                'parking',
                'wheelchair_access',
                'wifi',
                'coffee',
                'magazines',
            ],
            'equipment' => [
                'styling_chairs' => 4,
                'wash_stations' => 2,
                'dryers' => 3,
                'styling_tools' => 'complete_set',
            ],
        ]);

        // Create services
        $services = [
            [
                'name' => 'Klipning Dame',
                'description' => 'Professionel dameklipning med styling',
                'category' => 'hair_cut',
                'base_price' => 450.00,
                'duration_minutes' => 60,
                'color_code' => '#3b82f6',
                'tags' => ['popular', 'basic'],
                'sort_order' => 1,
                'is_featured' => true,
            ],
            [
                'name' => 'Klipning Herre',
                'description' => 'Moderne herreklipning',
                'category' => 'hair_cut',
                'base_price' => 350.00,
                'duration_minutes' => 45,
                'color_code' => '#10b981',
                'tags' => ['popular', 'basic'],
                'sort_order' => 2,
            ],
            [
                'name' => 'Farvning',
                'description' => 'Komplet hårfarvning med efterbehandling',
                'category' => 'hair_color',
                'base_price' => 850.00,
                'min_price' => 650.00,
                'max_price' => 1200.00,
                'pricing_type' => 'variable',
                'duration_minutes' => 120,
                'preparation_time_minutes' => 15,
                'color_code' => '#f59e0b',
                'tags' => ['color', 'premium'],
                'requirements' => ['allergy_test_required'],
                'sort_order' => 3,
                'is_featured' => true,
            ],
            [
                'name' => 'Frisering til Fest',
                'description' => 'Elegant festfrisure til særlige lejligheder',
                'category' => 'styling',
                'base_price' => 650.00,
                'duration_minutes' => 90,
                'advance_booking_hours' => 48,
                'color_code' => '#ec4899',
                'tags' => ['special_occasion', 'styling'],
                'sort_order' => 4,
            ],
            [
                'name' => 'Hårbehandling',
                'description' => 'Dyb behandling for beskadiget hår',
                'category' => 'treatment',
                'base_price' => 350.00,
                'duration_minutes' => 45,
                'color_code' => '#8b5cf6',
                'tags' => ['treatment', 'health'],
                'aftercare_instructions' => [
                    'Undgå varmt vand de første 24 timer',
                    'Brug sulfatfri shampoo',
                    'Kom til kontrol om 4 uger',
                ],
                'sort_order' => 5,
            ],
        ];

        foreach ($services as $serviceData) {
            Service::create($serviceData);
        }

        // Create availability rules for staff
        foreach ([$staff1, $staff2] as $staff) {
            $workingHours = $staff->working_hours;

            foreach ($workingHours as $dayOfWeek => $hours) {
                AvailabilityRule::create([
                    'location_id' => $location->id,
                    'user_id' => $staff->id,
                    'name' => "Arbejdstid {$staff->first_name} - " . ['', 'Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag'][$dayOfWeek],
                    'type' => 'regular',
                    'day_of_week' => $dayOfWeek,
                    'start_time' => $hours['start'],
                    'end_time' => $hours['end'],
                    'slot_duration_minutes' => 30,
                    'capacity' => 1,
                    'is_available' => true,
                ]);

                // Add lunch break
                if (isset($hours['start']) && $hours['start'] <= '12:00' && $hours['end'] >= '13:00') {
                    AvailabilityRule::create([
                        'location_id' => $location->id,
                        'user_id' => $staff->id,
                        'name' => "Frokostpause {$staff->first_name} - " . ['', 'Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag'][$dayOfWeek],
                        'type' => 'regular',
                        'day_of_week' => $dayOfWeek,
                        'start_time' => '12:00',
                        'end_time' => '13:00',
                        'is_available' => false,
                        'is_break' => true,
                        'reason' => 'Frokostpause',
                    ]);
                }
            }
        }

        // Create demo customers
        $customers = [
            [
                'first_name' => 'Sofie',
                'last_name' => 'Hansen',
                'email' => 'sofie.hansen@email.dk',
                'phone' => '+45 20 30 40 50',
                'gender' => 'female',
                'date_of_birth' => '1985-03-15',
                'service_preferences' => ['hair_cut', 'hair_color'],
                'total_visits' => 5,
                'total_spent' => 2250.00,
                'is_vip' => true,
                'last_visit_at' => now()->subDays(30),
                'first_visit_date' => now()->subMonths(8),
                'gdpr_consent_at' => now()->subMonths(8),
                'gdpr_consent_ip' => '192.168.1.100',
            ],
            [
                'first_name' => 'Lars',
                'last_name' => 'Andersen',
                'email' => 'lars.andersen@email.dk',
                'phone' => '+45 30 40 50 60',
                'gender' => 'male',
                'date_of_birth' => '1978-11-22',
                'service_preferences' => ['hair_cut'],
                'total_visits' => 3,
                'total_spent' => 1050.00,
                'last_visit_at' => now()->subDays(45),
                'first_visit_date' => now()->subMonths(4),
                'gdpr_consent_at' => now()->subMonths(4),
                'gdpr_consent_ip' => '192.168.1.101',
            ],
            [
                'first_name' => 'Emma',
                'last_name' => 'Kristensen',
                'email' => 'emma.kristensen@email.dk',
                'phone' => '+45 40 50 60 70',
                'gender' => 'female',
                'date_of_birth' => '1992-07-08',
                'service_preferences' => ['hair_cut', 'styling'],
                'total_visits' => 2,
                'total_spent' => 1100.00,
                'last_visit_at' => now()->subDays(60),
                'first_visit_date' => now()->subMonths(3),
                'gdpr_consent_at' => now()->subMonths(3),
                'gdpr_consent_ip' => '192.168.1.102',
            ],
        ];

        foreach ($customers as $customerData) {
            Customer::create($customerData);
        }

        $this->command->info('Tenant database seeded successfully!');
        $this->command->info('Created:');
        $this->command->info('- 1 Admin user (admin@demo-salon.dk / password)');
        $this->command->info('- 2 Staff members');
        $this->command->info('- 1 Location');
        $this->command->info('- 5 Services');
        $this->command->info('- 3 Demo customers');
        $this->command->info('- Availability rules for staff');
    }
}