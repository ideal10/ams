<?php

namespace App\Private\Calculators\Treasury\ICATax;

use Money\Money;

/**
 * Raw taxable-base inputs from the "Base Gravable" tab (legacy `id08`-`id09`,
 * `id11`-`id15`, `id18`-`id19`). `id10`/`id16` are derived, not inputs — see
 * TaxableBaseCalculator.
 */
readonly class TaxableBaseInput
{
    public function __construct(
        public Money $grossIncome,
        public Money $incomeOutsideMunicipality,
        public Money $returnsRebatesDiscounts,
        public Money $exportIncome,
        public Money $fixedAssetSalesIncome,
        public Money $excludedIncome,
        public Money $exemptIncome,
        public ?float $installedCapacityKw = null,
        public ?Money $energyLaw56TaxValue = null,
    ) {}
}
