<?php

namespace Database\Factories\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Organization\Models\Treasury\PropertyOwner;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<PropertyOwner>
 */
class PredioPropietarioFactory extends Factory
{
    protected $model = PropertyOwner::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fiscal_year' => $this->faker->unique()->numberBetween(2000, now()->year),
            'name' => $this->faker->name(),
            'identification_type' => $this->faker->randomElement(['cc', 'ce', 'nit']),
            'identification_number' => $this->faker->randomNumber(10, strict: true),
            'order' => $this->faker->numberBetween(1, 999),
            'is_main' => $this->faker->boolean(),
        ];
    }
}
