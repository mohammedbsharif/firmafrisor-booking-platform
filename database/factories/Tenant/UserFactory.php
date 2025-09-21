<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->optional(0.8)->phoneNumber(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => $this->faker->randomElement(['admin', 'staff', 'manager']),
            'is_active' => true,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'profile' => [
                'bio' => $this->faker->optional(0.6)->paragraph(),
                'specialties' => $this->faker->optional(0.7)->randomElements([
                    'haircuts', 'coloring', 'styling', 'highlights', 'perms', 'treatments', 'extensions', 'barbering'
                ], $this->faker->numberBetween(1, 4)),
                'experience_years' => $this->faker->optional(0.8)->numberBetween(1, 25),
                'certifications' => $this->faker->optional(0.5)->randomElements([
                    'Advanced Color Specialist', 'Master Stylist', 'Barbering Certificate', 'Keratin Treatment Specialist'
                ], $this->faker->numberBetween(0, 3)),
                'avatar_url' => null,
            ],
            'schedule' => [
                'monday' => ['09:00', '17:00'],
                'tuesday' => ['09:00', '17:00'],
                'wednesday' => ['09:00', '17:00'],
                'thursday' => ['09:00', '17:00'],
                'friday' => ['09:00', '17:00'],
                'saturday' => $this->faker->randomElement([['10:00', '16:00'], ['off', 'off']]),
                'sunday' => ['off', 'off'],
            ],
            'settings' => [
                'email_notifications' => $this->faker->boolean(80),
                'sms_notifications' => $this->faker->boolean(60),
                'booking_reminders' => $this->faker->boolean(90),
                'marketing_emails' => $this->faker->boolean(40),
                'preferred_language' => $this->faker->randomElement(['da', 'en']),
                'timezone' => 'Europe/Copenhagen',
            ],
            'last_login_at' => $this->faker->optional(0.9)->dateTimeBetween('-30 days', 'now'),
            'last_login_ip' => $this->faker->optional(0.9)->ipv4(),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
            'name' => 'Salon Administrator',
            'email' => 'admin@salon.test',
        ]);
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'staff',
        ]);
    }

    public function manager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'manager',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('base32secret'),
            'two_factor_recovery_codes' => encrypt(json_encode([
                'ABCD-1234',
                'EFGH-5678',
                'IJKL-9012',
                'MNOP-3456',
                'QRST-7890',
            ])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function partTimeSchedule(): static
    {
        return $this->state(fn (array $attributes) => [
            'schedule' => [
                'monday' => ['off', 'off'],
                'tuesday' => ['09:00', '17:00'],
                'wednesday' => ['09:00', '17:00'],
                'thursday' => ['off', 'off'],
                'friday' => ['09:00', '17:00'],
                'saturday' => ['10:00', '16:00'],
                'sunday' => ['off', 'off'],
            ],
        ]);
    }
}