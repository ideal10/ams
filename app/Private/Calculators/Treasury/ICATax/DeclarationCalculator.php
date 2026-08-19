<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Enums\Treasury\ICATax\DeclarationCalculationMode;
use App\Private\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Orchestrates a single declaration's liquidation, mirroring
 * teso-industria.php end to end. Unlike PropertyTax's assessment chain,
 * a Declaration is a self-contained, single-fiscal-year filing — every
 * input it needs (taxable base, activities, prior-year balances, advances)
 * is supplied directly on the context, not resolved by walking prior
 * Declaration rows.
 */
class DeclarationCalculator
{
    public function __construct(
        protected TaxableBaseCalculator $taxableBaseCalculator,
        protected ActivityDetailCalculator $activityDetailCalculator,
        protected IcaTaxCalculator $icaTaxCalculator,
        protected BillboardAndFireDepartmentCalculator $billboardAndFireDepartmentCalculator,
        protected DiscountAndInterestCalculator $discountAndInterestCalculator,
    ) {}

    public function calculate(CalculationContext $context): DeclarationCalculationResult
    {
        if ($context->calculationMode === DeclarationCalculationMode::MANUAL) {
            return $this->calculateManual($context);
        }

        return $this->calculateAutomatic($context);
    }

    private function calculateAutomatic(CalculationContext $context): DeclarationCalculationResult
    {
        $taxableBaseResult = $this->taxableBaseCalculator->calculate($context->taxableBase);

        $activityResults = array_map(
            fn (ActivityInput $activity): ActivityCalculationResult => $this->activityDetailCalculator->calculate($activity),
            $context->activities,
        );

        $icaTax = $this->icaTaxCalculator->calculate(
            $activityResults,
            $context->taxableBase->energyLaw56TaxValue,
            $context->minimumWageFloor,
        );

        $surcharges = $this->billboardAndFireDepartmentCalculator->calculate(
            $icaTax->industriaValue,
            $context->billboardConcept,
            $context->billboardEnabled,
            $context->fireDepartmentConcept,
            $context->fireDepartmentEnabled,
        );

        return $this->finish(
            context: $context,
            taxableBaseResult: $taxableBaseResult,
            activityResults: $activityResults,
            minimumWageFloorApplied: $icaTax->minimumWageFloorApplied,
            industriaValue: $icaTax->industriaValue,
            billboardValue: $surcharges->billboardValue,
            fireDepartmentValue: $surcharges->fireDepartmentValue,
        );
    }

    private function calculateManual(CalculationContext $context): DeclarationCalculationResult
    {
        $manual = $context->manualValues;

        return $this->finish(
            context: $context,
            taxableBaseResult: null,
            activityResults: [],
            minimumWageFloorApplied: false,
            industriaValue: $manual->industriaValue,
            billboardValue: $manual->billboardValue,
            fireDepartmentValue: $manual->fireDepartmentValue,
        );
    }

    /**
     * @param  array<int, ActivityCalculationResult>  $activityResults
     */
    private function finish(
        CalculationContext $context,
        ?TaxableBaseCalculationResult $taxableBaseResult,
        array $activityResults,
        bool $minimumWageFloorApplied,
        Money $industriaValue,
        Money $billboardValue,
        Money $fireDepartmentValue,
    ): DeclarationCalculationResult {
        $sanctionsValue = array_reduce(
            $context->sanctions,
            fn (Money $carry, SanctionInput $sanction): Money => $carry->add($sanction->value),
            MoneyFactory::zero(),
        );

        $totalTaxDue = $industriaValue
            ->add($billboardValue)
            ->add($fireDepartmentValue)
            ->add($context->additionalFinancialUnitsValue)
            ->add($context->securitySurchargeValue);

        $sumTotal = $totalTaxDue
            ->subtract($context->exemptionValue)
            ->subtract($context->withholdingsValue)
            ->subtract($context->selfWithholdingsValue)
            ->subtract($context->priorYearAdvanceValue)
            ->add($context->nextYearAdvanceValue)
            ->add($sanctionsValue)
            ->subtract($context->priorFavorBalanceValue);

        $zero = MoneyFactory::zero();
        $totalBalanceDue = $sumTotal->greaterThanOrEqual($zero) ? $sumTotal : $zero;
        $totalFavorBalance = $sumTotal->lessThan($zero) ? $sumTotal->absolute() : $zero;
        $amountToPay = $totalBalanceDue;

        $discountAndInterest = $this->discountAndInterestCalculator->calculate(
            $industriaValue,
            $billboardValue,
            $fireDepartmentValue,
            $context->discount,
            $context->interest,
        );

        $totalPayable = LegacyRounding::toNearestThousandHalfUp(
            $amountToPay
                ->subtract($discountAndInterest->totalDiscount)
                ->add($discountAndInterest->totalInterest)
        );

        $total = $totalPayable->add($context->voluntaryPaymentValue);

        return new DeclarationCalculationResult(
            context: $context,
            taxableBaseResult: $taxableBaseResult,
            activityResults: $activityResults,
            minimumWageFloorApplied: $minimumWageFloorApplied,
            industriaTaxValue: $industriaValue,
            billboardTaxValue: $billboardValue,
            fireDepartmentSurchargeValue: $fireDepartmentValue,
            totalTaxDue: $totalTaxDue,
            sanctionsValue: $sanctionsValue,
            totalBalanceDue: $totalBalanceDue,
            totalFavorBalance: $totalFavorBalance,
            amountToPay: $amountToPay,
            promptPaymentDiscountValue: $discountAndInterest->totalDiscount,
            latePaymentInterestValue: $discountAndInterest->totalInterest,
            totalPayable: $totalPayable,
            total: $total,
        );
    }
}
