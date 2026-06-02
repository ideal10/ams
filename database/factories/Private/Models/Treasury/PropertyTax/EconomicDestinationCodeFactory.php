<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\EconomicDestinationCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<EconomicDestinationCode>
 */
class EconomicDestinationCodeFactory extends Factory
{
    protected $model = EconomicDestinationCode::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->randomLetter())
        ];
    }
}
