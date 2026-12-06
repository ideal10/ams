<?php

namespace Database\Factories\Office\Models\Treasury;

use App\Office\Models\Treasury\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    protected $model = Property::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration_number' => $this->faker->optional(0.25)->bothify('***-#######'),
            'cadastral_code' => $this->faker->numerify('#########################'),
        ];
    }
}
