<?php

namespace Database\Factories\Office\Models\Treasury\PropertyTax;

use App\Office\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Office\Models\Treasury\PropertyTax\ConceptCap;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConceptCap>
 */
class ConceptCapFactory extends Factory
{
    protected $model = ConceptCap::class;

    public function definition(): array
    {
        return [
            'type' => ConceptCapType::PREV_AMOUNT_PERCENTAGE,
            'values' => [80.0],
            'priority' => 100,
        ];
    }

    public function law44(): static
    {
        return $this->state([
            'type' => ConceptCapType::LAW44_OF_1990,
            'values' => [80.0],
            'priority' => 50,
        ]);
    }
}
