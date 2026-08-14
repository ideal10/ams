<?php

namespace App\Private\Calculators\Treasury\ICATax;

use Money\Money;

readonly class IcaTaxCalculationResult
{
    public function __construct(
        public Money $totalActivityValue,
        public Money $industriaValue,
        public bool $minimumWageFloorApplied,
    ) {}
}
