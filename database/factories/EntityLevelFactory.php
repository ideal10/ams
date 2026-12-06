<?php

namespace Database\Factories;

use App\Models\EntityLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EntityLevel>
 */
class EntityLevelFactory extends Factory
{
    protected $model = EntityLevel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'sort_order' => $this->faker->numberBetween(0, 100),
        ];
    }
}
