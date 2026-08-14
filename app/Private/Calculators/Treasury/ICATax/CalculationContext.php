<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Enums\Treasury\ICATax\DeclarationCalculationMode;
use App\Private\Models\Treasury\ICATax\Concept;
use Money\Money;

readonly class CalculationContext
{
    /**
     * @param  array<int, ActivityInput>  $activities  Ignored in manual mode.
     * @param  array<int, SanctionInput>  $sanctions
     */
    public function __construct(
        public int $fiscalYear,
        public string $taxpayerIdentificationNumber,
        public DeclarationCalculationMode $calculationMode,
        public ?TaxableBaseInput $taxableBase,
        public array $activities,
        public Money $minimumWageFloor,
        public ?Concept $billboardConcept,
        public bool $billboardEnabled,
        public ?Concept $fireDepartmentConcept,
        public bool $fireDepartmentEnabled,
        public RateApplicability $discount,
        public RateApplicability $interest,
        public array $sanctions,
        public Money $additionalFinancialUnitsValue,
        public Money $securitySurchargeValue,
        public Money $exemptionValue,
        public Money $withholdingsValue,
        public Money $selfWithholdingsValue,
        public Money $priorYearAdvanceValue,
        public Money $nextYearAdvanceValue,
        public Money $priorFavorBalanceValue,
        public Money $voluntaryPaymentValue,
        public ?ManualDeclarationValues $manualValues = null,
    ) {}
}
