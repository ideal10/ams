<?php

namespace App\Private\Calculators\Treasury\ICATax;

use Money\Money;

readonly class DiscountAndInterestResult
{
    public function __construct(
        public Money $totalDiscount,
        public Money $totalInterest,
    ) {}
}
