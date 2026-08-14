<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\DeclarationTaxableBase;
use Money\Money;

readonly class TaxableBaseCalculationResult
{
    public function __construct(
        public TaxableBaseInput $input,
        public Money $incomeInMunicipality,
        public Money $taxableBase,
    ) {}

    public function toModel(?Declaration $declaration = null): DeclarationTaxableBase
    {
        $base = new DeclarationTaxableBase;
        $base->gross_income = $this->input->grossIncome;
        $base->income_outside_municipality = $this->input->incomeOutsideMunicipality;
        $base->income_in_municipality = $this->incomeInMunicipality;
        $base->returns_rebates_discounts = $this->input->returnsRebatesDiscounts;
        $base->export_income = $this->input->exportIncome;
        $base->fixed_asset_sales_income = $this->input->fixedAssetSalesIncome;
        $base->excluded_income = $this->input->excludedIncome;
        $base->exempt_income = $this->input->exemptIncome;
        $base->taxable_base = $this->taxableBase;
        $base->installed_capacity_kw = $this->input->installedCapacityKw;
        $base->energy_law_56_tax_value = $this->input->energyLaw56TaxValue;

        if ($declaration !== null) {
            $base->declaration()->associate($declaration);
        }

        return $base;
    }
}
