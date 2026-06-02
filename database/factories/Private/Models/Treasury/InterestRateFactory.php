<?php

namespace Database\Factories\Private\Models\Treasury;

use App\Private\Models\Treasury\InterestRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InterestRate>
 */
class InterestRateFactory extends Factory
{
    protected $model = InterestRate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'applies_in_year' => now()->year,
            'applies_in_month' => now()->month,
            'late_rate' => $this->faker->randomFloat(2, 0, 25),
            'current_rate' => $this->faker->randomFloat(2, 0, 25),
        ];
    }
}
