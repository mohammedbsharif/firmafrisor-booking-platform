<?php

namespace Database\Factories\Tenant;

use App\Models\Tenant\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant\Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        $serviceNames = [
            'Haircut' => ['Cut', 'Styling', 'Wash'],
            'Hair Coloring' => ['Color', 'Highlights', 'Lowlights', 'Root Touch-up'],
            'Hair Treatment' => ['Deep Conditioning', 'Keratin Treatment', 'Scalp Treatment'],
            'Styling' => ['Blowout', 'Updo', 'Curls', 'Straightening'],
            'Chemical Services' => ['Perm', 'Relaxer', 'Brazilian Blowout'],
            'Extensions' => ['Tape-in', 'Clip-in', 'Sew-in', 'Fusion'],
            'Beard Services' => ['Beard Trim', 'Beard Styling', 'Hot Towel Shave'],
        ];

        $category = $this->faker->randomElement(array_keys($serviceNames));
        $serviceType = $this->faker->randomElement($serviceNames[$category]);
        $name = $serviceType . ' Service';

        $duration = $this->faker->randomElement([30, 45, 60, 90, 120, 180]);
        $basePrice = $this->faker->numberBetween(20, 300);

        return [
            'name' => $name,
            'description' => $this->faker->optional(0.8)->paragraph(),
            'category' => $category,
            'duration' => $duration,
            'price' => $basePrice,
            'is_active' => true,
            'requires_consultation' => $this->faker->boolean(20),
            'online_booking_enabled' => $this->faker->boolean(90),
            'preparation_time' => $this->faker->randomElement([0, 5, 10, 15]),
            'cleanup_time' => $this->faker->randomElement([0, 5, 10, 15]),
            'skill_level' => $this->faker->randomElement(['beginner', 'intermediate', 'advanced', 'expert']),
            'service_details' => [
                'includes' => $this->faker->optional(0.7)->randomElements([
                    'Consultation', 'Wash', 'Blow dry', 'Styling', 'Product application', 'Aftercare advice'
                ], $this->faker->numberBetween(2, 4)),
                'requirements' => $this->faker->optional(0.3)->randomElements([
                    'Patch test required 48h before', 'Hair must be clean', 'No recent chemical treatments'
                ], $this->faker->numberBetween(1, 2)),
                'contraindications' => $this->faker->optional(0.2)->randomElements([
                    'Pregnancy', 'Open wounds on scalp', 'Recent hair transplant', 'Severe allergies'
                ], $this->faker->numberBetween(1, 2)),
            ],
            'pricing_tiers' => [
                'junior_stylist' => $basePrice * 0.8,
                'senior_stylist' => $basePrice,
                'master_stylist' => $basePrice * 1.2,
            ],
            'booking_rules' => [
                'min_advance_booking' => $this->faker->randomElement([1, 2, 24, 48]), // hours
                'max_advance_booking' => $this->faker->randomElement([30, 60, 90]), // days
                'cancellation_policy' => $this->faker->randomElement(['24h', '48h', '72h']),
                'no_show_fee' => $this->faker->optional(0.5)->numberBetween(25, 100),
            ],
            'staff_requirements' => [
                'required_skills' => $this->faker->optional(0.6)->randomElements([
                    'color_specialist', 'cutting_expert', 'chemical_services', 'extension_specialist'
                ], $this->faker->numberBetween(1, 2)),
                'minimum_experience' => $this->faker->randomElement([0, 1, 2, 5]),
                'required_certifications' => $this->faker->optional(0.3)->randomElements([
                    'Advanced Color', 'Keratin Specialist', 'Extension Certified'
                ], $this->faker->numberBetween(1, 2)),
            ],
            'commission_rate' => $this->faker->numberBetween(30, 70), // percentage
            'tax_rate' => 25, // Danish VAT
            'sort_order' => $this->faker->numberBetween(1, 100),
        ];
    }

    public function haircut(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Classic Haircut',
            'category' => 'Haircut',
            'duration' => 45,
            'price' => 350,
            'skill_level' => 'intermediate',
            'online_booking_enabled' => true,
            'requires_consultation' => false,
        ]);
    }

    public function coloring(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Hair Coloring',
            'category' => 'Hair Coloring',
            'duration' => 120,
            'price' => 800,
            'skill_level' => 'advanced',
            'requires_consultation' => true,
            'booking_rules' => [
                'min_advance_booking' => 48,
                'max_advance_booking' => 60,
                'cancellation_policy' => '48h',
                'no_show_fee' => 200,
            ],
            'service_details' => [
                'requirements' => ['Patch test required 48h before'],
                'contraindications' => ['Pregnancy', 'Open wounds on scalp'],
            ],
        ]);
    }

    public function quickService(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Express Blowout',
            'category' => 'Styling',
            'duration' => 30,
            'price' => 200,
            'skill_level' => 'beginner',
            'online_booking_enabled' => true,
            'requires_consultation' => false,
            'preparation_time' => 0,
            'cleanup_time' => 5,
        ]);
    }

    public function premiumService(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Luxury Treatment Package',
            'category' => 'Hair Treatment',
            'duration' => 180,
            'price' => 1500,
            'skill_level' => 'expert',
            'requires_consultation' => true,
            'online_booking_enabled' => false, // Requires phone booking
            'booking_rules' => [
                'min_advance_booking' => 72,
                'max_advance_booking' => 90,
                'cancellation_policy' => '72h',
                'no_show_fee' => 500,
            ],
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'online_booking_enabled' => false,
        ]);
    }

    public function consultationRequired(): static
    {
        return $this->state(fn (array $attributes) => [
            'requires_consultation' => true,
            'online_booking_enabled' => false,
        ]);
    }
}