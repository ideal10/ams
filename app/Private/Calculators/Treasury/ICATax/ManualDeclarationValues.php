<?php

namespace App\Private\Calculators\Treasury\ICATax;

use Money\Money;

/**
 * Legacy `tpcalculo == '2'` (manual mode): the taxpayer/official types the
 * industria/avisos/bomberil/sanctions/interest totals directly, skipping
 * every derivation in TaxableBaseCalculator/ActivityDetailCalculator/
 * IcaTaxCalculator/BillboardAndFireDepartmentCalculator (see
 * teso-industria.php:774-801, :799-800, :905, :1067). The shared downstream
 * roll-up (id25 onward) still applies regardless of mode.
 */
readonly class ManualDeclarationValues
{
    public function __construct(
        public Money $industriaValue,
        public Money $billboardValue,
        public Money $fireDepartmentValue,
        public Money $sanctionsValue,
        public Money $interestValue,
    ) {}
}
