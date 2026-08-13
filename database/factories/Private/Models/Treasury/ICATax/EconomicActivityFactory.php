<?php

namespace Database\Factories\Private\Models\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\EconomicActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EconomicActivity>
 */
class EconomicActivityFactory extends Factory
{
    protected $model = EconomicActivity::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('####'),
            'name' => $this->faker->unique()->sentence(3),
            'rate' => $this->faker->randomFloat(3, 2, 11.04),
            'division_code' => $this->faker->numerify('##'),
            'group_code' => $this->faker->numerify('###'),
            'section_code' => $this->faker->randomLetter(),
            'version' => 4,
        ];
    }
}
