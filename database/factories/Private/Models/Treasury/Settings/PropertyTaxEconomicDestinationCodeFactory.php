<?php

namespace Database\Factories\Private\Models\Treasury\Settings;

use App\Private\Models\Treasury\Settings\PropertyTaxEconomicDestinationCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<PropertyTaxEconomicDestinationCode>
 */
class PropertyTaxEconomicDestinationCodeFactory extends Factory
{
    protected $model = PropertyTaxEconomicDestinationCode::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->randomLetter())
        ];
    }
}
