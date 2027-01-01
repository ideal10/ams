<?php

namespace Database\Factories\Office\Models\Treasury;

use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Support\LocalDate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyRecord>
 */
class PropertyRecordFactory extends Factory
{
    protected $model = PropertyRecord::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $square_meters = $this->faker->randomNumber(3);

        return [
            'fiscal_year' => $this->faker->numberBetween(2000, LocalDate::at()->year),
            'address' => $this->faker->address,
            'appraisal_value' => $this->faker->randomFloat(2, max: 999_999_999),
            'stratum' => $this->faker->numberBetween(1, 6),
            'hectares' => $this->faker->randomNumber(3),
            'square_meters' => $square_meters,
            'built_area' => $this->faker->numberBetween(0, $square_meters),
            'economic_destination_code' => strtoupper($this->faker->randomLetter()),
        ];
    }
}
