<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Mirrors teso-industria.php:955-1068. Legacy implements this as an 8-way
 * `switch` over a 3-character `S`/`N` string (one per component); since each
 * component's flag is independent, applying the percentage per-component
 * when its flag is enabled produces the same result without the switch.
 */
class DiscountAndInterestCalculator
{
    public function calculate(
        Money $industriaValue,
        Money $billboardValue,
        Money $fireDepartmentValue,
        RateApplicability $discount,
        RateApplicability $interest,
    ): DiscountAndInterestResult {
        $totalDiscount = $this->sumApplicable($industriaValue, $billboardValue, $fireDepartmentValue, $discount);
        $totalInterest = $this->sumApplicable($industriaValue, $billboardValue, $fireDepartmentValue, $interest);

        return new DiscountAndInterestResult(
            totalDiscount: $totalDiscount,
            totalInterest: $totalInterest,
        );
    }

    private function sumApplicable(
        Money $industriaValue,
        Money $billboardValue,
        Money $fireDepartmentValue,
        RateApplicability $applicability,
    ): Money {
        if ($applicability->percentage === null || $applicability->percentage == 0.0) {
            return MoneyFactory::zero();
        }

        $total = MoneyFactory::zero();

        if ($applicability->industria) {
            $total = $total->add($this->percentageOf($industriaValue, $applicability->percentage));
        }

        if ($applicability->billboard) {
            $total = $total->add($this->percentageOf($billboardValue, $applicability->percentage));
        }

        if ($applicability->fireDepartment) {
            $total = $total->add($this->percentageOf($fireDepartmentValue, $applicability->percentage));
        }

        return $total;
    }

    private function percentageOf(Money $value, float $percentage): Money
    {
        $amount = (float) MoneyFactory::toDecimalString($value) * ($percentage / 100);

        return MoneyFactory::fromDecimalString((string) $amount);
    }
}
