<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\AuditLog;
use App\Models\Tenant\User;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\AuditLog>
 */
class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    public function definition(): array
    {
        $events = [
            'booking.created', 'booking.updated', 'booking.cancelled', 'booking.completed',
            'customer.created', 'customer.updated', 'customer.deleted',
            'user.login', 'user.logout', 'user.created', 'user.updated',
            'service.created', 'service.updated', 'service.deleted',
            'payment.processed', 'payment.refunded',
            'email.sent', 'sms.sent',
            'gdpr.export_requested', 'gdpr.data_erased',
        ];

        $event = $this->faker->randomElement($events);
        $auditableType = $this->getAuditableTypeForEvent($event);

        return [
            'event' => $event,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableType ? $auditableType::factory() : null,
            'user_id' => $this->faker->optional(0.8)->randomElement([null, User::factory()]),
            'ip_address' => $this->faker->ipv4(),
            'user_agent' => $this->faker->userAgent(),
            'properties' => $this->getPropertiesForEvent($event),
            'tags' => $this->faker->optional(0.3)->randomElements([
                'critical', 'security', 'gdpr', 'payment', 'system'
            ], $this->faker->numberBetween(1, 2)),
            'created_at' => $this->faker->dateTimeBetween('-1 year', 'now'),
        ];
    }

    private function getAuditableTypeForEvent(string $event): ?string
    {
        $mapping = [
            'booking.created' => Booking::class,
            'booking.updated' => Booking::class,
            'booking.cancelled' => Booking::class,
            'booking.completed' => Booking::class,
            'customer.created' => Customer::class,
            'customer.updated' => Customer::class,
            'customer.deleted' => Customer::class,
            'user.login' => User::class,
            'user.logout' => User::class,
            'user.created' => User::class,
            'user.updated' => User::class,
        ];

        return $mapping[$event] ?? null;
    }

    private function getPropertiesForEvent(string $event): array
    {
        switch ($event) {
            case 'booking.created':
                return [
                    'booking_number' => 'BK' . $this->faker->unique()->numberBetween(10000, 99999),
                    'service' => $this->faker->randomElement(['Haircut', 'Coloring', 'Styling']),
                    'amount' => $this->faker->numberBetween(100, 1000),
                ];

            case 'booking.updated':
                return [
                    'changed_fields' => $this->faker->randomElements(['start_time', 'service_id', 'notes'], 2),
                    'old_values' => ['start_time' => '2024-01-15 10:00:00'],
                    'new_values' => ['start_time' => '2024-01-15 14:00:00'],
                ];

            case 'user.login':
                return [
                    'login_method' => $this->faker->randomElement(['password', '2fa', 'remember_token']),
                    'success' => true,
                ];

            case 'payment.processed':
                return [
                    'amount' => $this->faker->numberBetween(100, 1000),
                    'currency' => 'DKK',
                    'payment_method' => $this->faker->randomElement(['card', 'cash', 'mobile_pay']),
                    'transaction_id' => $this->faker->uuid(),
                ];

            case 'gdpr.export_requested':
                return [
                    'data_types' => ['bookings', 'customer_data', 'payments'],
                    'format' => 'json',
                    'status' => 'pending',
                ];

            default:
                return [
                    'action' => $event,
                    'timestamp' => now()->toISOString(),
                ];
        }
    }

    public function bookingEvent(): static
    {
        return $this->state(fn (array $attributes) => [
            'event' => $this->faker->randomElement([
                'booking.created', 'booking.updated', 'booking.cancelled', 'booking.completed'
            ]),
            'auditable_type' => Booking::class,
            'auditable_id' => Booking::factory(),
            'tags' => ['booking'],
        ]);
    }

    public function securityEvent(): static
    {
        return $this->state(fn (array $attributes) => [
            'event' => $this->faker->randomElement([
                'user.login', 'user.logout', 'user.failed_login', 'user.password_changed'
            ]),
            'auditable_type' => User::class,
            'auditable_id' => User::factory(),
            'tags' => ['security'],
            'properties' => [
                'success' => $this->faker->boolean(80),
                'attempts' => $this->faker->numberBetween(1, 3),
                'ip_address' => $this->faker->ipv4(),
            ],
        ]);
    }

    public function gdprEvent(): static
    {
        return $this->state(fn (array $attributes) => [
            'event' => $this->faker->randomElement([
                'gdpr.export_requested', 'gdpr.data_erased', 'gdpr.consent_given', 'gdpr.consent_withdrawn'
            ]),
            'auditable_type' => Customer::class,
            'auditable_id' => Customer::factory(),
            'tags' => ['gdpr', 'critical'],
        ]);
    }

    public function systemEvent(): static
    {
        return $this->state(fn (array $attributes) => [
            'event' => $this->faker->randomElement([
                'system.backup_created', 'system.maintenance_start', 'system.maintenance_end'
            ]),
            'auditable_type' => null,
            'auditable_id' => null,
            'user_id' => null,
            'tags' => ['system'],
        ]);
    }

    public function critical(): static
    {
        return $this->state(fn (array $attributes) => [
            'tags' => array_merge($attributes['tags'] ?? [], ['critical']),
        ]);
    }
}