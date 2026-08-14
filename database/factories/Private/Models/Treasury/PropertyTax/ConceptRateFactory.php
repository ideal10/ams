<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConceptRate>
 */
class ConceptRateFactory extends Factory
{
    protected $model = ConceptRate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'value' => $this->faker->randomFloat(2, 0, 25), // Random rate between 0% and 25%
            'divisor' => 100, // Assuming a percentage rate
            'applies_from_year' => null,
            'applies_to_year' => null,
            'applies_from_month' => null,
            'applies_to_month' => null,
        ];
    }
}
