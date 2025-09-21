<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use App\Models\Tenant\Location;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\Booking>
 */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        $startTime = $this->faker->dateTimeBetween('+1 day', '+30 days');
        $startTime->setTime(
            $this->faker->numberBetween(9, 17),
            $this->faker->randomElement([0, 15, 30, 45])
        );

        $duration = $this->faker->randomElement([30, 45, 60, 90, 120]);
        $endTime = (clone $startTime)->addMinutes($duration);

        $basePrice = $this->faker->numberBetween(100, 800);
        $taxRate = 25; // Danish VAT
        $taxAmount = $basePrice * ($taxRate / 100);
        $totalPrice = $basePrice + $taxAmount;

        return [
            'customer_id' => Customer::factory(),
            'user_id' => User::factory()->staff(),
            'service_id' => Service::factory(),
            'location_id' => Location::factory(),
            'booking_number' => $this->generateBookingNumber(),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration' => $duration,
            'status' => $this->faker->randomElement(['confirmed', 'pending', 'completed', 'cancelled', 'no_show']),
            'base_price' => $basePrice,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_price' => $totalPrice,
            'payment_status' => $this->faker->randomElement(['pending', 'paid', 'refunded', 'partial']),
            'payment_method' => $this->faker->randomElement(['cash', 'card', 'mobile_pay', 'online']),
            'notes' => $this->faker->optional(0.3)->paragraph(),
            'internal_notes' => $this->faker->optional(0.2)->sentence(),
            'booking_source' => $this->faker->randomElement(['online', 'phone', 'walk_in', 'app']),
            'reminder_sent' => $this->faker->boolean(60),
            'confirmation_sent' => $this->faker->boolean(90),
            'feedback_requested' => false,
            'rating' => null,
            'review' => null,
            'metadata' => [
                'ip_address' => $this->faker->optional(0.7)->ipv4(),
                'user_agent' => $this->faker->optional(0.7)->userAgent(),
                'utm_source' => $this->faker->optional(0.3)->randomElement(['google', 'facebook', 'direct', 'email']),
                'referrer' => $this->faker->optional(0.2)->url(),
                'booking_preferences' => [
                    'language' => $this->faker->randomElement(['da', 'en']),
                    'notifications' => [
                        'email' => $this->faker->boolean(80),
                        'sms' => $this->faker->boolean(60),
                    ],
                ],
            ],
            'created_at' => function (array $attributes) {
                return $this->faker->dateTimeBetween(
                    (clone $attributes['start_time'])->subDays(30),
                    (clone $attributes['start_time'])->subHours(1)
                );
            },
        ];
    }

    private function generateBookingNumber(): string
    {
        return 'BK' . date('Y') . str_pad($this->faker->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT);
    }

    public function today(): static
    {
        return $this->state(function (array $attributes) {
            $startTime = Carbon::today()->addHours($this->faker->numberBetween(9, 17));
            $startTime->addMinutes($this->faker->randomElement([0, 15, 30, 45]));

            return [
                'start_time' => $startTime,
                'end_time' => (clone $startTime)->addMinutes($attributes['duration'] ?? 60),
                'created_at' => $startTime->copy()->subDays($this->faker->numberBetween(1, 7)),
            ];
        });
    }

    public function upcoming(): static
    {
        return $this->state(function (array $attributes) {
            $startTime = $this->faker->dateTimeBetween('+1 hour', '+7 days');
            $startTime->setTime(
                $this->faker->numberBetween(9, 17),
                $this->faker->randomElement([0, 15, 30, 45])
            );

            return [
                'start_time' => $startTime,
                'end_time' => (clone $startTime)->addMinutes($attributes['duration'] ?? 60),
                'status' => 'confirmed',
            ];
        });
    }

    public function past(): static
    {
        return $this->state(function (array $attributes) {
            $startTime = $this->faker->dateTimeBetween('-30 days', '-1 day');
            $startTime->setTime(
                $this->faker->numberBetween(9, 17),
                $this->faker->randomElement([0, 15, 30, 45])
            );

            return [
                'start_time' => $startTime,
                'end_time' => (clone $startTime)->addMinutes($attributes['duration'] ?? 60),
                'status' => $this->faker->randomElement(['completed', 'no_show']),
                'payment_status' => 'paid',
                'created_at' => $startTime->copy()->subDays($this->faker->numberBetween(1, 7)),
            ];
        });
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'confirmed',
            'confirmation_sent' => true,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'confirmation_sent' => false,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'completed',
            'payment_status' => 'paid',
            'feedback_requested' => $this->faker->boolean(70),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'cancelled',
            'payment_status' => $this->faker->randomElement(['refunded', 'pending']),
            'internal_notes' => 'Cancelled by ' . $this->faker->randomElement(['customer', 'staff', 'system']),
        ]);
    }

    public function noShow(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'no_show',
            'payment_status' => 'paid', // No-show fee
            'internal_notes' => 'Customer did not show up for appointment',
        ]);
    }

    public function withRating(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'completed',
            'rating' => $this->faker->numberBetween(1, 5),
            'review' => $this->faker->optional(0.7)->paragraph(),
            'feedback_requested' => true,
        ]);
    }

    public function onlineBooking(): static
    {
        return $this->state(fn (array $attributes) => [
            'booking_source' => 'online',
            'metadata' => array_merge($attributes['metadata'] ?? [], [
                'ip_address' => $this->faker->ipv4(),
                'user_agent' => $this->faker->userAgent(),
                'utm_source' => $this->faker->randomElement(['google', 'facebook', 'direct']),
            ]),
        ]);
    }

    public function walkIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'booking_source' => 'walk_in',
            'payment_method' => $this->faker->randomElement(['cash', 'card']),
            'created_at' => $attributes['start_time'],
        ]);
    }

    public function highValue(): static
    {
        return $this->state(fn (array $attributes) => [
            'base_price' => $this->faker->numberBetween(800, 2000),
            'total_price' => function (array $attributes) {
                return $attributes['base_price'] * 1.25; // Including VAT
            },
            'service_id' => Service::factory()->premiumService(),
        ]);
    }

    public function recurring(): static
    {
        return $this->state(fn (array $attributes) => [
            'metadata' => array_merge($attributes['metadata'] ?? [], [
                'is_recurring' => true,
                'recurring_frequency' => $this->faker->randomElement(['weekly', 'biweekly', 'monthly']),
                'recurring_until' => $this->faker->dateTimeBetween('+3 months', '+1 year'),
            ]),
        ]);
    }
}