<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\Declaration;
use Illuminate\Support\Collection;
use Money\Money;

readonly class DeclarationCalculationResult
{
    /**
     * @param  array<int, ActivityCalculationResult>  $activityResults
     */
    public function __construct(
        public CalculationContext $context,
        public ?TaxableBaseCalculationResult $taxableBaseResult,
        public array $activityResults,
        public bool $minimumWageFloorApplied,
        public Money $industriaTaxValue,
        public Money $billboardTaxValue,
        public Money $fireDepartmentSurchargeValue,
        public Money $totalTaxDue,
        public Money $sanctionsValue,
        public Money $totalBalanceDue,
        public Money $totalFavorBalance,
        public Money $amountToPay,
        public Money $promptPaymentDiscountValue,
        public Money $latePaymentInterestValue,
        public Money $totalPayable,
        public Money $total,
    ) {}

    public function toModel(): Declaration
    {
        $declaration = new Declaration;
        $declaration->fiscal_year = $this->context->fiscalYear;
        $declaration->taxpayer_identification_number = $this->context->taxpayerIdentificationNumber;
        $declaration->calculation_mode = $this->context->calculationMode;
        $declaration->industria_tax_value = $this->industriaTaxValue;
        $declaration->billboard_tax_value = $this->billboardTaxValue;
        $declaration->additional_financial_units_value = $this->context->additionalFinancialUnitsValue;
        $declaration->fire_department_surcharge_value = $this->fireDepartmentSurchargeValue;
        $declaration->security_surcharge_value = $this->context->securitySurchargeValue;
        $declaration->total_tax_due = $this->totalTaxDue;
        $declaration->exemption_value = $this->context->exemptionValue;
        $declaration->withholdings_value = $this->context->withholdingsValue;
        $declaration->self_withholdings_value = $this->context->selfWithholdingsValue;
        $declaration->prior_year_advance_value = $this->context->priorYearAdvanceValue;
        $declaration->next_year_advance_value = $this->context->nextYearAdvanceValue;
        $declaration->sanctions_value = $this->sanctionsValue;
        $declaration->prior_favor_balance_value = $this->context->priorFavorBalanceValue;
        $declaration->total_balance_due = $this->totalBalanceDue;
        $declaration->total_favor_balance = $this->totalFavorBalance;
        $declaration->amount_to_pay = $this->amountToPay;
        $declaration->discount_percentage = $this->context->discount->percentage;
        $declaration->prompt_payment_discount_value = $this->promptPaymentDiscountValue;
        $declaration->interest_percentage = $this->context->interest->percentage;
        $declaration->late_payment_interest_value = $this->latePaymentInterestValue;
        $declaration->total_payable = $this->totalPayable;
        $declaration->voluntary_payment_value = $this->context->voluntaryPaymentValue;
        $declaration->total = $this->total;
        $declaration->minimum_wage_floor_applied = $this->minimumWageFloorApplied;

        if ($this->taxableBaseResult !== null) {
            $declaration->setRelation('taxableBase', $this->taxableBaseResult->toModel($declaration));
        }

        $declaration->setRelation(
            'activityDetails',
            new Collection(array_map(
                fn (ActivityCalculationResult $result): mixed => $result->toModel($declaration),
                $this->activityResults,
            )),
        );

        $declaration->setRelation(
            'sanctions',
            new Collection(array_map(
                fn (SanctionInput $sanction): mixed => $sanction->toModel($declaration),
                $this->context->sanctions,
            )),
        );

        return $declaration;
    }
}
