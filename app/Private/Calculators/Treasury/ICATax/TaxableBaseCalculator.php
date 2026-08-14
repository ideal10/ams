<?php

namespace App\Private\Calculators\Treasury\ICATax;

/**
 * Mirrors teso-industria.php's "Base Gravable" tab: `id10` = id08 - id09;
 * `id16` = id10 - (id11 + id12 + id13 + id14 + id15).
 */
class TaxableBaseCalculator
{
    public function calculate(TaxableBaseInput $input): TaxableBaseCalculationResult
    {
        $incomeInMunicipality = $input->grossIncome->subtract($input->incomeOutsideMunicipality);

        $taxableBase = $incomeInMunicipality
            ->subtract($input->returnsRebatesDiscounts)
            ->subtract($input->exportIncome)
            ->subtract($input->fixedAssetSalesIncome)
            ->subtract($input->excludedIncome)
            ->subtract($input->exemptIncome);

        return new TaxableBaseCalculationResult(
            input: $input,
            incomeInMunicipality: $incomeInMunicipality,
            taxableBase: $taxableBase,
        );
    }
}
