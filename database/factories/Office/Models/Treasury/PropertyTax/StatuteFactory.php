<?php

namespace Database\Factories\Office\Models\Treasury\PropertyTax;

use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Support\LocalDate;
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
            'applies_from_year' => LocalDate::at()->year,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'administrative_charge' => $this->faker->randomFloat(2, 0, 100),
            'has_incentive_discount_on_debt' => $this->faker->boolean(),
            'interest_start_year' => LocalDate::at()->year,
            'interest_start_month' => 1,
            'round_to_thousands' => false,
            'applies_backlog' => false,
        ];
    }
}
