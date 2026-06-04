<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

class FiscalYearAssessmentCalculator
{
    public function __construct(
        protected AssessmentDetailCalculator $detail_calculator = new AssessmentDetailCalculator,
    ) {}

    public function calculate(CalculationContext $context): AssessmentCalculationResult
    {
        $details = array_map(
            fn ($rate_setting): DetailCalculationResult => $this->detail_calculator->calculate($rate_setting, $context),
            $context->rateSettings,
        );

        return new AssessmentCalculationResult(
            context: $context,
            details: $details,
            totalValue: array_sum(array_map(fn (DetailCalculationResult $detail): float => $detail->value, $details)),
            totalIncentiveDiscount: array_sum(array_map(fn (DetailCalculationResult $detail): float => $detail->incentiveDiscount ?? 0.0, $details)),
            totalInterest: array_sum(array_map(fn (DetailCalculationResult $detail): float => $detail->interest ?? 0.0, $details)),
            totalInterestDiscount: array_sum(array_map(fn (DetailCalculationResult $detail): float => $detail->interestDiscount ?? 0.0, $details)),
            total: array_sum(array_map(fn (DetailCalculationResult $detail): float => $detail->total, $details)),
        );
    }
}
