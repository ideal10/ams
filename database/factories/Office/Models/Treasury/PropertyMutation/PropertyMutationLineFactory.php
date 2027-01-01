<?php

namespace Database\Factories\Office\Models\Treasury\PropertyMutation;

use App\Enums\IdType;
use App\Office\Enums\Treasury\PropertyMutationOperation;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Office\Support\LocalDate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMutationLine>
 */
class PropertyMutationLineFactory extends Factory
{
    protected $model = PropertyMutationLine::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mutation_id' => PropertyMutationFactory::new(),
            'position' => 1,
            'operation' => PropertyMutationOperation::INSCRIBE,
            'cadastral_code' => $this->faker->numerify('#########################'),
            'fiscal_year' => LocalDate::at()->year,
            'address' => $this->faker->streetAddress(),
            'appraisal_value' => '20000.00',
            'hectares' => 0,
            'square_meters' => 120,
            'built_area' => 80,
            'stratum' => 2,
            'economic_destination_code' => 'A',
        ];
    }

    /**
     * Gives the line one main owner.
     */
    public function withMainOwner(string $identificationNumber = '1000000001'): static
    {
        return $this->has(
            PropertyMutationLineOwnerFactory::new()->state([
                'order' => 1,
                'identification_type' => IdType::CC,
                'identification_number' => $identificationNumber,
                'is_main' => true,
            ]),
            'owners',
        );
    }
}
