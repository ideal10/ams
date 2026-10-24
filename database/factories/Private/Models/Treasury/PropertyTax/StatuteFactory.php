<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Statute>
 */
class StatuteFactory extends Factory
{
    protected $model = Statute::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->sentence(3),
            'applies_from_year' => now()->year,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'administrative_charge' => $this->faker->randomFloat(2, 0, 100),
            'has_incentive_discount_on_debt' => $this->faker->boolean(),
            'interest_start_year' => now()->year,
            'interest_start_month' => 1,
            'round_to_thousands' => false,
            'applies_backlog' => false,
        ];
    }
}
