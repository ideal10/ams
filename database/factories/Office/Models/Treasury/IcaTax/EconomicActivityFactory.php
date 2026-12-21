<?php

namespace Database\Factories\Office\Models\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EconomicActivity>
 */
class EconomicActivityFactory extends Factory
{
    protected $model = EconomicActivity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('####'),
            'name' => mb_strtoupper($this->faker->words(3, true)),
            'activity_type' => ActivityType::COMMERCIAL,
            'ciiu_version' => '4',
            'is_active' => true,
        ];
    }

    /**
     * With a rate per mil from the given year on.
     */
    public function withRate(string $ratePerMil, int $fromYear = 2020): static
    {
        return $this->afterCreating(fn (EconomicActivity $activity) => $activity->rates()->create([
            'valid_from_year' => $fromYear,
            'rate_per_mil' => $ratePerMil,
        ]));
    }
}
