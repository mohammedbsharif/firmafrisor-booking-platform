<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        $firstName = $this->faker->firstName();
        $lastName = $this->faker->lastName();

        return [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->phoneNumber(),
            'date_of_birth' => $this->faker->optional(0.6)->date('Y-m-d', '-18 years'),
            'gender' => $this->faker->randomElement(['male', 'female', 'other', null]),
            'notes' => $this->faker->optional(0.3)->paragraph(),
            'preferences' => [
                'preferred_staff' => null,
                'preferred_time_slots' => $this->faker->optional(0.5)->randomElements([
                    'morning', 'afternoon', 'evening'
                ], $this->faker->numberBetween(1, 2)),
                'hair_type' => $this->faker->optional(0.7)->randomElement([
                    'straight', 'wavy', 'curly', 'coily', 'fine', 'thick', 'damaged', 'color-treated'
                ]),
                'allergies' => $this->faker->optional(0.2)->randomElements([
                    'PPD', 'ammonia', 'formaldehyde', 'fragrances', 'latex'
                ], $this->faker->numberBetween(1, 2)),
                'skin_sensitivity' => $this->faker->optional(0.3)->randomElement(['low', 'medium', 'high']),
                'communication_preference' => $this->faker->randomElement(['email', 'sms', 'both']),
            ],
            'marketing_consent' => $this->faker->boolean(70),
            'marketing_consent_date' => function (array $attributes) {
                return $attributes['marketing_consent'] ? $this->faker->dateTimeBetween('-1 year', 'now') : null;
            },
            'privacy_consent' => true,
            'privacy_consent_date' => $this->faker->dateTimeBetween('-1 year', 'now'),
            'last_visit' => $this->faker->optional(0.8)->dateTimeBetween('-1 year', 'now'),
            'total_visits' => $this->faker->numberBetween(0, 50),
            'total_spent' => $this->faker->numberBetween(0, 10000),
            'is_vip' => $this->faker->boolean(10),
            'tags' => $this->faker->optional(0.4)->randomElements([
                'regular', 'new-client', 'loyal', 'high-value', 'birthday-month', 'referral'
            ], $this->faker->numberBetween(1, 3)),
            'created_at' => $this->faker->dateTimeBetween('-2 years', 'now'),
        ];
    }

    public function newCustomer(): static
    {
        return $this->state(fn (array $attributes) => [
            'last_visit' => null,
            'total_visits' => 0,
            'total_spent' => 0,
            'is_vip' => false,
            'tags' => ['new-client'],
            'created_at' => now(),
        ]);
    }

    public function regularCustomer(): static
    {
        return $this->state(fn (array $attributes) => [
            'last_visit' => $this->faker->dateTimeBetween('-3 months', 'now'),
            'total_visits' => $this->faker->numberBetween(5, 25),
            'total_spent' => $this->faker->numberBetween(1000, 5000),
            'tags' => ['regular'],
        ]);
    }

    public function vipCustomer(): static
    {
        return $this->state(fn (array $attributes) => [
            'last_visit' => $this->faker->dateTimeBetween('-1 month', 'now'),
            'total_visits' => $this->faker->numberBetween(20, 100),
            'total_spent' => $this->faker->numberBetween(5000, 20000),
            'is_vip' => true,
            'tags' => ['vip', 'high-value', 'loyal'],
            'preferences' => array_merge($attributes['preferences'] ?? [], [
                'preferred_staff' => 1, // Will be set to actual staff ID in tests
            ]),
        ]);
    }

    public function withoutMarketingConsent(): static
    {
        return $this->state(fn (array $attributes) => [
            'marketing_consent' => false,
            'marketing_consent_date' => null,
        ]);
    }

    public function birthdayThisMonth(): static
    {
        return $this->state(fn (array $attributes) => [
            'date_of_birth' => $this->faker->date('Y-m-d', '-25 years')->format('Y-' . date('m') . '-d'),
            'tags' => array_merge($attributes['tags'] ?? [], ['birthday-month']),
        ]);
    }

    public function withAllergies(): static
    {
        return $this->state(fn (array $attributes) => [
            'preferences' => array_merge($attributes['preferences'] ?? [], [
                'allergies' => ['PPD', 'ammonia'],
                'skin_sensitivity' => 'high',
            ]),
            'notes' => 'IMPORTANT: Customer has allergies to PPD and ammonia. Always perform patch test.',
        ]);
    }
}