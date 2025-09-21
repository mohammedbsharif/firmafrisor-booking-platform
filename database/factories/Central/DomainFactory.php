<?php

namespace Database\Factories\Central;

use App\Models\Central\Domain;
use App\Models\Central\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Central\Domain>
 */
class DomainFactory extends Factory
{
    protected $model = Domain::class;

    public function definition(): array
    {
        return [
            'domain' => $this->faker->unique()->domainName(),
            'tenant_id' => Tenant::factory(),
        ];
    }

    public function subdomain(): static
    {
        return $this->state(fn (array $attributes) => [
            'domain' => $this->faker->unique()->slug() . '.firmafrisor.dk',
        ]);
    }

    public function localhost(): static
    {
        return $this->state(fn (array $attributes) => [
            'domain' => $this->faker->unique()->slug() . '.localhost',
        ]);
    }

    public function customDomain(): static
    {
        return $this->state(fn (array $attributes) => [
            'domain' => $this->faker->unique()->domainName(),
        ]);
    }
}