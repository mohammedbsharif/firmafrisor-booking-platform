<?php

namespace Database\Factories\Central;

use App\Models\Central\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Central\Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $businessName = $this->faker->company();

        return [
            'id' => $this->faker->unique()->slug(),
            'name' => $businessName,
            'email' => $this->faker->unique()->safeEmail(),
            'plan' => $this->faker->randomElement(['basic', 'premium', 'enterprise']),
            'data' => [
                'business_name' => $businessName,
                'business_type' => $this->faker->randomElement(['hair_salon', 'beauty_salon', 'barbershop', 'spa']),
                'phone' => $this->faker->phoneNumber(),
                'address' => [
                    'street' => $this->faker->streetAddress(),
                    'city' => $this->faker->city(),
                    'postal_code' => $this->faker->postcode(),
                    'country' => 'Denmark',
                ],
                'timezone' => $this->faker->randomElement(['Europe/Copenhagen', 'Europe/Stockholm', 'Europe/Oslo']),
                'currency' => $this->faker->randomElement(['DKK', 'SEK', 'NOK', 'EUR']),
                'language' => $this->faker->randomElement(['da', 'sv', 'no', 'en']),
                'business_hours' => [
                    'monday' => ['09:00', '17:00'],
                    'tuesday' => ['09:00', '17:00'],
                    'wednesday' => ['09:00', '17:00'],
                    'thursday' => ['09:00', '17:00'],
                    'friday' => ['09:00', '17:00'],
                    'saturday' => ['10:00', '16:00'],
                    'sunday' => ['closed', 'closed'],
                ],
                'features' => [
                    'online_booking' => $this->faker->boolean(80),
                    'notifications' => $this->faker->boolean(90),
                    'analytics' => $this->faker->boolean(70),
                    'multi_location' => $this->faker->boolean(30),
                    'custom_branding' => $this->faker->boolean(50),
                    'advanced_reporting' => $this->faker->boolean(40),
                ],
                'branding' => [
                    'primary_color' => $this->faker->hexColor(),
                    'secondary_color' => $this->faker->hexColor(),
                    'logo_url' => null,
                    'favicon_url' => null,
                ],
                'limits' => [
                    'max_bookings_per_month' => $this->faker->numberBetween(100, 5000),
                    'max_staff_members' => $this->faker->numberBetween(1, 50),
                    'max_locations' => $this->faker->numberBetween(1, 10),
                    'max_services' => $this->faker->numberBetween(5, 100),
                ],
                'billing' => [
                    'vat_number' => $this->faker->optional()->regexify('[A-Z]{2}[0-9]{8}'),
                    'billing_email' => $this->faker->optional()->safeEmail(),
                    'invoice_address' => [
                        'company_name' => $businessName,
                        'street' => $this->faker->streetAddress(),
                        'city' => $this->faker->city(),
                        'postal_code' => $this->faker->postcode(),
                        'country' => 'Denmark',
                    ],
                ],
            ],
            'created_at' => $this->faker->dateTimeBetween('-1 year', 'now'),
            'trial_ends_at' => $this->faker->optional(0.3)->dateTimeBetween('now', '+30 days'),
            'paused_at' => $this->faker->optional(0.1)->dateTimeBetween('-6 months', 'now'),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'paused_at' => null,
            'trial_ends_at' => null,
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes) => [
            'paused_at' => $this->faker->dateTimeBetween('-6 months', 'now'),
        ]);
    }

    public function onTrial(): static
    {
        return $this->state(fn (array $attributes) => [
            'trial_ends_at' => $this->faker->dateTimeBetween('now', '+30 days'),
            'paused_at' => null,
        ]);
    }

    public function premium(): static
    {
        return $this->state(fn (array $attributes) => [
            'plan' => 'premium',
            'data' => array_merge($attributes['data'] ?? [], [
                'features' => [
                    'online_booking' => true,
                    'notifications' => true,
                    'analytics' => true,
                    'multi_location' => true,
                    'custom_branding' => true,
                    'advanced_reporting' => true,
                ],
                'limits' => [
                    'max_bookings_per_month' => 5000,
                    'max_staff_members' => 50,
                    'max_locations' => 10,
                    'max_services' => 100,
                ],
            ]),
        ]);
    }

    public function basic(): static
    {
        return $this->state(fn (array $attributes) => [
            'plan' => 'basic',
            'data' => array_merge($attributes['data'] ?? [], [
                'features' => [
                    'online_booking' => true,
                    'notifications' => true,
                    'analytics' => false,
                    'multi_location' => false,
                    'custom_branding' => false,
                    'advanced_reporting' => false,
                ],
                'limits' => [
                    'max_bookings_per_month' => 100,
                    'max_staff_members' => 5,
                    'max_locations' => 1,
                    'max_services' => 20,
                ],
            ]),
        ]);
    }
}