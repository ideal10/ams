<?php

namespace App\Private\Calculators\Treasury\ICATax;

use Money\Money;

/**
 * Legacy `tpcalculo == '2'` (manual mode): the taxpayer/official types the
 * industria/avisos/bomberil totals directly, skipping every derivation in
 * TaxableBaseCalculator/ActivityDetailCalculator/IcaTaxCalculator/
 * BillboardAndFireDepartmentCalculator (see teso-industria.php:774-801,
 * :799-800, :905). Sanctions (tesoindustria_san, id31) and discount/interest
 * (id36/id37) are entered the same way — a sanctions repeater and
 * percentage-based RateApplicability inputs on CalculationContext — for both
 * modes in legacy, so they aren't part of this DTO; DeclarationCalculator's
 * shared downstream roll-up (id25 onward) applies regardless of mode.
 */
readonly class ManualDeclarationValues
{
    public function __construct(
        public Money $industriaValue,
        public Money $billboardValue,
        public Money $fireDepartmentValue,
    ) {}
}
