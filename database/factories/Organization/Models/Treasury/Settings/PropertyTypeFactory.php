<?php

namespace Database\Factories\Organization\Models\Treasury\Settings;

use App\Organization\Models\Treasury\Settings\PropertyType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<PropertyType>
 */
class PropertyTypeFactory extends Factory
{
    protected $model = PropertyType::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->lastName(),
            'code' => $this->faker->unique()->numberBetween(0, 99),
        ];
    }
}
