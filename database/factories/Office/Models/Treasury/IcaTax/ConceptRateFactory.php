<?php

namespace Database\Factories\Office\Models\Treasury\IcaTax;

use App\Office\Models\Treasury\IcaTax\ConceptRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConceptRate>
 */
class ConceptRateFactory extends Factory
{
    protected $model = ConceptRate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'concept_id' => ConceptFactory::new(),
            'valid_from_year' => 2020,
            'rate' => '15',
            'divisor' => 100,
        ];
    }
}
