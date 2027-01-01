<?php

namespace Database\Factories\Office\Models\Treasury;

use App\Office\Models\Treasury\InterestRate;
use App\Office\Support\LocalDate;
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
            'applies_in_year' => LocalDate::at()->year,
            'applies_in_month' => LocalDate::at()->month,
            'late_rate' => $this->faker->randomFloat(2, 0, 25),
            'current_rate' => $this->faker->randomFloat(2, 0, 25),
        ];
    }
}
