<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\RateSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateSetting>
 */
class RateSettingFactory extends Factory
{
    protected $model = RateSetting::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'property',
            'value' => $this->faker->randomFloat(2, 0, 25), // Random rate between 0% and 25%
            'divisor' => 100, // Assuming a percentage rate
            'has_incentive_discount' => false,
            'has_interest' => true,
            'has_interest_discount' => false,
            'applies_from_year' => now()->year,
            'applies_to_year' => null,
            'applies_from_month' => 1,
            'applies_to_month' => null,
        ];
    }
}
