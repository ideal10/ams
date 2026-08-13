<?php

namespace Database\Factories\Private\Models\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\Sanction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sanction>
 */
class SanctionFactory extends Factory
{
    protected $model = Sanction::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->sentence(3),
            'rate' => $this->faker->randomFloat(2, 0, 200),
            'legacy_sanction_id' => $this->faker->unique()->numerify('##'),
        ];
    }
}
