<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Support\Money\MoneyFactory;
use Money\Money;

class FiscalYearAssessmentCalculator
{
    public function __construct(
        protected AssessmentDetailCalculator $detail_calculator,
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
            totalValue: $this->sum($details, fn (DetailCalculationResult $detail): Money => $detail->value),
            totalIncentiveDiscount: $this->sum($details, fn (DetailCalculationResult $detail): ?Money => $detail->incentiveDiscount),
            totalInterest: $this->sum($details, fn (DetailCalculationResult $detail): ?Money => $detail->interest),
            totalInterestDiscount: $this->sum($details, fn (DetailCalculationResult $detail): ?Money => $detail->interestDiscount),
            total: $this->sum($details, fn (DetailCalculationResult $detail): Money => $detail->total),
        );
    }

    /**
     * @param  array<int, DetailCalculationResult>  $details
     */
    private function sum(array $details, callable $extractor): Money
    {
        return array_reduce(
            $details,
            fn (Money $carry, DetailCalculationResult $detail): Money => $carry->add($extractor($detail) ?? MoneyFactory::zero()),
            MoneyFactory::zero(),
        );
    }
}
