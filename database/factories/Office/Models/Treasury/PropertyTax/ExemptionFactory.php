<?php

namespace Database\Factories\Office\Models\Treasury\PropertyTax;

use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exemption>
 */
class ExemptionFactory extends Factory
{
    protected $model = Exemption::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => ExemptionKind::EXONERATION,
            'property_id' => PropertyFactory::new(),
            'consecutive' => $this->faker->unique()->numberBetween(1, 1_000_000),
            'amount' => $this->faker->randomFloat(2, 1000, 100_000),
            'document_path' => 'exemption-proofs/resolucion.pdf',
            'document_filename' => 'resolucion.pdf',
        ];
    }

    public function exemption(): static
    {
        return $this->state(fn (): array => ['kind' => ExemptionKind::EXEMPTION]);
    }
}
