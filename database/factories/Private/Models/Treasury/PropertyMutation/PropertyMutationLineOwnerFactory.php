<?php

namespace Database\Factories\Private\Models\Treasury\PropertyMutation;

use App\Enums\IdType;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMutationLineOwner>
 */
class PropertyMutationLineOwnerFactory extends Factory
{
    protected $model = PropertyMutationLineOwner::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'line_id' => PropertyMutationLineFactory::new(),
            'order' => 1,
            'name' => $this->faker->name(),
            'identification_type' => IdType::CC,
            'identification_number' => $this->faker->numerify('##########'),
            'is_main' => true,
        ];
    }
}
