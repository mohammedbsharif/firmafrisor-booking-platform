<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\ActionToken;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\ActionToken>
 */
class ActionTokenFactory extends Factory
{
    protected $model = ActionToken::class;

    public function definition(): array
    {
        return [
            'token' => Str::random(64),
            'action' => $this->faker->randomElement(['reschedule', 'cancel', 'confirm', 'feedback']),
            'tokenable_type' => $this->faker->randomElement([Booking::class, Customer::class]),
            'tokenable_id' => function (array $attributes) {
                return $attributes['tokenable_type']::factory();
            },
            'data' => [
                'ip_address' => $this->faker->ipv4(),
                'user_agent' => $this->faker->userAgent(),
                'created_via' => $this->faker->randomElement(['email', 'sms', 'web']),
            ],
            'expires_at' => $this->faker->dateTimeBetween('+1 day', '+30 days'),
            'used_at' => null,
            'max_uses' => 1,
            'uses_count' => 0,
        ];
    }

    public function reschedule(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => 'reschedule',
            'tokenable_type' => Booking::class,
            'expires_at' => $this->faker->dateTimeBetween('+1 hour', '+7 days'),
        ]);
    }

    public function cancel(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => 'cancel',
            'tokenable_type' => Booking::class,
            'expires_at' => $this->faker->dateTimeBetween('+1 hour', '+7 days'),
        ]);
    }

    public function confirm(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => 'confirm',
            'tokenable_type' => Booking::class,
            'expires_at' => $this->faker->dateTimeBetween('+1 hour', '+24 hours'),
        ]);
    }

    public function feedback(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => 'feedback',
            'tokenable_type' => Booking::class,
            'expires_at' => $this->faker->dateTimeBetween('+1 day', '+30 days'),
        ]);
    }

    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => $this->faker->dateTimeBetween('-7 days', 'now'),
            'uses_count' => 1,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => $this->faker->dateTimeBetween('-7 days', '-1 hour'),
        ]);
    }

    public function multiUse(): static
    {
        return $this->state(fn (array $attributes) => [
            'max_uses' => $this->faker->numberBetween(3, 10),
            'uses_count' => $this->faker->numberBetween(0, 2),
        ]);
    }
}