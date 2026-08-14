<?php

namespace App\Private\Calculators\Treasury\ICATax;

use Money\Money;

readonly class BillboardAndFireDepartmentResult
{
    public function __construct(
        public Money $billboardValue,
        public Money $fireDepartmentValue,
    ) {}
}
