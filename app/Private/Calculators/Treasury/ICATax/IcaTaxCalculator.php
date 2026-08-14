<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Mirrors teso-industria.php:757-765 — sums the per-activity tax values
 * (plus the Ley 56 de 1981 energy tax, if any) and floors the result at the
 * municipality's configured minimum ("salariomin", despite the name not
 * necessarily the legal SMLMV).
 */
class IcaTaxCalculator
{
    /**
     * @param  array<int, ActivityCalculationResult>  $activityResults
     */
    public function calculate(
        array $activityResults,
        ?Money $energyLaw56TaxValue,
        Money $minimumWageFloor,
    ): IcaTaxCalculationResult {
        $totalActivityValue = array_reduce(
            $activityResults,
            fn (Money $carry, ActivityCalculationResult $result): Money => $carry->add($result->value),
            MoneyFactory::zero(),
        );

        $industria = LegacyRounding::toNearestThousand(
            $totalActivityValue->add($energyLaw56TaxValue ?? MoneyFactory::zero())
        );

        $minimumWageFloorApplied = $industria->lessThanOrEqual($minimumWageFloor);

        return new IcaTaxCalculationResult(
            totalActivityValue: $totalActivityValue,
            industriaValue: $minimumWageFloorApplied ? $minimumWageFloor : $industria,
            minimumWageFloorApplied: $minimumWageFloorApplied,
        );
    }
}
