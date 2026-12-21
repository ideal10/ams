<?php

namespace Database\Factories\Office\Models\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SanctionRule>
 */
class SanctionRuleFactory extends Factory
{
    protected $model = SanctionRule::class;

    /**
     * Art. 641 ET: 5 % of the tax per month or fraction late, up to 100 %.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => SanctionKind::LATE_FILING,
            'name' => 'Extemporaneidad',
            'valid_from_year' => 2020,
            'base' => SanctionBase::TOTAL_TAX,
            'rate' => '5',
            'per_month' => true,
            'maximum_rate' => '100',
            'financiero_code' => '00',
            'statute_reference' => 'Art. 641 ET',
            'is_active' => true,
        ];
    }

    /**
     * Art. 644 ET: 10 % of the higher amount to pay of a correction.
     */
    public function correction(): static
    {
        return $this->state([
            'kind' => SanctionKind::CORRECTION,
            'name' => 'Corrección',
            'base' => SanctionBase::CORRECTION_DIFFERENCE,
            'rate' => '10',
            'per_month' => false,
            'maximum_rate' => null,
            'statute_reference' => 'Art. 644 ET',
        ]);
    }
}
