<?php

namespace Database\Factories\Private\Models\Treasury\PropertyTax;

use App\Private\Enums\Treasury\PropertyTax\RateCapType;
use App\Private\Models\Treasury\PropertyTax\RateCap;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateCap>
 */
class RateCapFactory extends Factory
{
    protected $model = RateCap::class;

    public function definition(): array
    {
        return [
            'type' => RateCapType::PREV_AMOUNT_PERCENTAGE,
            'values' => [80.0],
            'priority' => 100,
        ];
    }

    public function law44(): static
    {
        return $this->state([
            'type' => RateCapType::LAW44_OF_1990,
            'values' => [80.0],
            'priority' => 50,
        ]);
    }
}
