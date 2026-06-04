<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

class PropertyTaxCalculator
{
    public function __construct(
        protected FiscalYearAssessmentCalculator $fiscal_year_calculator = new FiscalYearAssessmentCalculator,
    ) {}

    /**
     * @param  array<int, CalculationContext>  $contexts
     * @return array<int, AssessmentCalculationResult>
     */
    public function calculate(array $contexts): array
    {
        return array_map(
            fn (CalculationContext $context): AssessmentCalculationResult => $this->fiscal_year_calculator->calculate($context),
            $contexts,
        );
    }
}
