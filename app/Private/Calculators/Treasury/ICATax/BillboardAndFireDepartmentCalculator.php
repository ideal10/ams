<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\Concept;
use App\Private\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Mirrors teso-industria.php:774-797 — avisos y tableros and sobretasa
 * bomberil are each a percentage of the (already floored) industria value,
 * resolved from the Concept catalog's billboard/fire_department rates, and
 * only computed when the corresponding municipal toggle is enabled
 * (`sinavisos`/`acbom` in legacy).
 */
class BillboardAndFireDepartmentCalculator
{
    public function calculate(
        Money $industriaValue,
        ?Concept $billboardConcept,
        bool $billboardEnabled,
        ?Concept $fireDepartmentConcept,
        bool $fireDepartmentEnabled,
    ): BillboardAndFireDepartmentResult {
        return new BillboardAndFireDepartmentResult(
            billboardValue: $billboardEnabled && $billboardConcept !== null
                ? $this->percentageOf($industriaValue, (float) $billboardConcept->value)
                : MoneyFactory::zero(),
            fireDepartmentValue: $fireDepartmentEnabled && $fireDepartmentConcept !== null
                ? $this->percentageOf($industriaValue, (float) $fireDepartmentConcept->value)
                : MoneyFactory::zero(),
        );
    }

    private function percentageOf(Money $value, float $percentage): Money
    {
        $amount = (float) MoneyFactory::toDecimalString($value) * ($percentage / 100);

        return LegacyRounding::toNearestThousand(MoneyFactory::fromDecimalString((string) $amount));
    }
}
