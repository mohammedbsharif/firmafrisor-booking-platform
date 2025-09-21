<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->randomElement([
                'Main Salon',
                'Downtown Location',
                'Shopping Center Salon',
                'Westside Branch',
                'City Center Studio',
            ]),
            'address' => [
                'street' => $this->faker->streetAddress(),
                'city' => $this->faker->city(),
                'postal_code' => $this->faker->postcode(),
                'country' => 'Denmark',
                'coordinates' => [
                    'lat' => $this->faker->latitude(55.6, 55.8), // Copenhagen area
                    'lng' => $this->faker->longitude(12.4, 12.7),
                ],
            ],
            'phone' => $this->faker->phoneNumber(),
            'email' => $this->faker->optional(0.7)->safeEmail(),
            'is_active' => true,
            'is_primary' => false,
            'business_hours' => [
                'monday' => ['09:00', '18:00'],
                'tuesday' => ['09:00', '18:00'],
                'wednesday' => ['09:00', '18:00'],
                'thursday' => ['09:00', '20:00'],
                'friday' => ['09:00', '18:00'],
                'saturday' => ['09:00', '16:00'],
                'sunday' => ['closed', 'closed'],
            ],
            'capacity' => $this->faker->numberBetween(2, 10),
            'facilities' => $this->faker->randomElements([
                'parking', 'wheelchair_accessible', 'wifi', 'waiting_area',
                'refreshments', 'air_conditioning', 'music_system', 'private_rooms'
            ], $this->faker->numberBetween(2, 6)),
            'services_offered' => $this->faker->randomElements([
                'haircuts', 'coloring', 'styling', 'treatments', 'extensions',
                'barbering', 'eyebrow_services', 'makeup'
            ], $this->faker->numberBetween(3, 6)),
            'equipment' => [
                'styling_chairs' => $this->faker->numberBetween(3, 8),
                'wash_stations' => $this->faker->numberBetween(2, 4),
                'dryer_stations' => $this->faker->numberBetween(2, 6),
                'color_stations' => $this->faker->numberBetween(1, 3),
                'private_rooms' => $this->faker->numberBetween(0, 2),
            ],
            'settings' => [
                'online_booking_enabled' => $this->faker->boolean(90),
                'walk_ins_accepted' => $this->faker->boolean(70),
                'booking_buffer_time' => $this->faker->randomElement([0, 5, 10, 15]),
                'max_advance_booking_days' => $this->faker->randomElement([30, 60, 90]),
                'timezone' => 'Europe/Copenhagen',
                'default_appointment_duration' => 60,
                'auto_confirm_bookings' => $this->faker->boolean(80),
            ],
            'staff_count' => $this->faker->numberBetween(2, 8),
            'sort_order' => $this->faker->numberBetween(1, 10),
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Main Salon',
            'is_primary' => true,
            'sort_order' => 1,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'settings' => array_merge($attributes['settings'] ?? [], [
                'online_booking_enabled' => false,
                'walk_ins_accepted' => false,
            ]),
        ]);
    }

    public function small(): static
    {
        return $this->state(fn (array $attributes) => [
            'capacity' => $this->faker->numberBetween(1, 3),
            'equipment' => [
                'styling_chairs' => 2,
                'wash_stations' => 1,
                'dryer_stations' => 2,
                'color_stations' => 1,
                'private_rooms' => 0,
            ],
            'staff_count' => $this->faker->numberBetween(1, 3),
        ]);
    }

    public function large(): static
    {
        return $this->state(fn (array $attributes) => [
            'capacity' => $this->faker->numberBetween(8, 15),
            'equipment' => [
                'styling_chairs' => $this->faker->numberBetween(8, 12),
                'wash_stations' => $this->faker->numberBetween(4, 6),
                'dryer_stations' => $this->faker->numberBetween(6, 10),
                'color_stations' => $this->faker->numberBetween(3, 5),
                'private_rooms' => $this->faker->numberBetween(2, 4),
            ],
            'staff_count' => $this->faker->numberBetween(8, 15),
            'facilities' => [
                'parking', 'wheelchair_accessible', 'wifi', 'waiting_area',
                'refreshments', 'air_conditioning', 'music_system', 'private_rooms'
            ],
        ]);
    }

    public function walkInsOnly(): static
    {
        return $this->state(fn (array $attributes) => [
            'settings' => array_merge($attributes['settings'] ?? [], [
                'online_booking_enabled' => false,
                'walk_ins_accepted' => true,
                'auto_confirm_bookings' => true,
            ]),
        ]);
    }

    public function onlineBookingOnly(): static
    {
        return $this->state(fn (array $attributes) => [
            'settings' => array_merge($attributes['settings'] ?? [], [
                'online_booking_enabled' => true,
                'walk_ins_accepted' => false,
                'auto_confirm_bookings' => true,
            ]),
        ]);
    }

    public function withExtendedHours(): static
    {
        return $this->state(fn (array $attributes) => [
            'business_hours' => [
                'monday' => ['08:00', '20:00'],
                'tuesday' => ['08:00', '20:00'],
                'wednesday' => ['08:00', '20:00'],
                'thursday' => ['08:00', '21:00'],
                'friday' => ['08:00', '20:00'],
                'saturday' => ['08:00', '18:00'],
                'sunday' => ['10:00', '16:00'],
            ],
        ]);
    }

    public function weekendOnly(): static
    {
        return $this->state(fn (array $attributes) => [
            'business_hours' => [
                'monday' => ['closed', 'closed'],
                'tuesday' => ['closed', 'closed'],
                'wednesday' => ['closed', 'closed'],
                'thursday' => ['closed', 'closed'],
                'friday' => ['closed', 'closed'],
                'saturday' => ['09:00', '18:00'],
                'sunday' => ['10:00', '16:00'],
            ],
        ]);
    }
}