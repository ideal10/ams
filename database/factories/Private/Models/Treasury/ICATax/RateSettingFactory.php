<?php

namespace Database\Factories\Private\Models\Treasury\ICATax;

use App\Private\Enums\Treasury\ICATax\RateSettingType;
use App\Private\Models\Treasury\ICATax\RateSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateSetting>
 */
class RateSettingFactory extends Factory
{
    protected $model = RateSetting::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => $this->faker->randomElement(RateSettingType::cases())->value,
            'value' => $this->faker->randomFloat(2, 2, 11.04),
            'applies_from_year' => now()->year,
            'applies_to_year' => null,
            'legacy_concept_code' => null,
        ];
    }
}
