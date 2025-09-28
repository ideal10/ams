<?php

namespace Database\Factories\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting>
 */
class PropertyTaxRateSettingFactory extends Factory
{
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
            'has_interest_discount' => false,
            'applies_from_year' => null,
            'applies_to_year' => null,
            'applies_from_month' => null,
            'applies_to_month' => null
        ];
    }
}
