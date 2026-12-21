<?php

namespace Database\Factories\Office\Models\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YearSetting>
 */
class YearSettingFactory extends Factory
{
    protected $model = YearSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fiscal_year' => (int) now()->format('Y') - 1,
            'round_activity_tax' => false,
            'interest_mode' => InterestMode::DAILY,
            'max_installments' => 1,
        ];
    }
}
