<?php

namespace Database\Factories\Office\Models\Treasury\PropertyTax;

use App\Office\Models\Treasury\PropertyTax\EconomicDestination;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EconomicDestination>
 */
class EconomicDestinationFactory extends Factory
{
    protected $model = EconomicDestination::class;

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
