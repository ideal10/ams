<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

class PropertyTaxCalculator
{
    public function __construct(
        protected FiscalYearAssessmentCalculator $fiscal_year_calculator,
    ) {}

    /**
     * Calculate assessments for an ordered list of contexts, threading the in-memory result
     * of each fiscal year forward as the `previousResult` of the next.
     *
     * Using the in-memory `AssessmentCalculationResult` (rather than converting to a model
     * and re-querying) means rate-cap callables always have access to prior-year detail
     * amounts even when those assessments have not been persisted yet.
     *
     * Contexts must arrive in ascending fiscal-year order (as `PropertyTaxCalculationService`
     * guarantees via `orderBy('fiscal_year')`).
     *
     * @param  array<CalculationContext>  $contexts
     * @return array<AssessmentCalculationResult>
     */
    public function calculate(array $contexts): array
    {
        $results = [];
        $previousResult = null;

        foreach ($contexts as $context) {
            if ($context->previousResult === null && $previousResult !== null) {
                $context = new CalculationContext(
                    record: $context->record,
                    statute: $context->statute,
                    rateSettings: $context->rateSettings,
                    interestEnabled: $context->interestEnabled,
                    incentiveDiscountEnabled: $context->incentiveDiscountEnabled,
                    interestDiscountEnabled: $context->interestDiscountEnabled,
                    incentiveDiscount: $context->incentiveDiscount,
                    interestDiscount: $context->interestDiscount,
                    interestCalculator: $context->interestCalculator,
                    now: $context->now,
                    to: $context->to,
                    previousResult: $previousResult,
                );
            }

            $result = $this->fiscal_year_calculator->calculate($context);
            $results[] = $result;
            $previousResult = $result;
        }

        return $results;
    }
}
