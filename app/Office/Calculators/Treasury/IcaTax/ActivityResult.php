<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use Money\Money;

final readonly class ActivityResult
{
    public function __construct(
        public ActivityInput $input,
        public Money $tax,
    ) {}
}
