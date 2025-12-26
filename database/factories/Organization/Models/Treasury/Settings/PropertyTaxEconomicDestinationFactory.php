<?php

namespace Database\Factories\Organization\Models\Treasury\Settings;

use App\Organization\Models\Treasury\Settings\PropertyTaxEconomicDestination;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<PropertyTaxEconomicDestination>
 */
class PropertyTaxEconomicDestinationFactory extends Factory
{
    protected $model = PropertyTaxEconomicDestination::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->lastName()
        ];
    }
}
