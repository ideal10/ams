<?php

namespace Database\Factories\Private\Models\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMutation>
 */
class PropertyMutationFactory extends Factory
{
    protected $model = PropertyMutation::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'consecutive' => $this->faker->unique()->numberBetween(1, 1_000_000),
            'status' => PropertyMutationStatus::DRAFT,
            'document_path' => 'property-mutation-proofs/resolucion.pdf',
            'document_filename' => 'resolucion.pdf',
        ];
    }

    public function withoutDocument(): static
    {
        return $this->state(fn (): array => ['document_path' => null, 'document_filename' => null]);
    }
}
