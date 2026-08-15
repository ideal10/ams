<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Concept>
 */
class ConceptFactory extends Factory
{
    protected $model = Concept::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => true,
            'has_interest_discount' => false,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Concept $concept) {
            if ($concept->rates()->doesntExist()) {
                ConceptRate::factory()->for($concept, 'concept')->create();
            }
        });
    }
}
