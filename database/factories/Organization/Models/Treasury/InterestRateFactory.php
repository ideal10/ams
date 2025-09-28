<?php

namespace Database\Factories\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Organization\Models\Treasury\InterestRate>
 */
class InterestRateFactory extends Factory
{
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
            'late_rate' => $this->faker->randomFloat(2, 0, 25), // Random late rate between 0% and 25%
            'current_rate' => $this->faker->randomFloat(2, 0, 25), // Random current rate between 0% and 25%
        ];
    }
}
