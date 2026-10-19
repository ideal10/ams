<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;

class PropertyTaxCalculator
{
    public function __construct(
        protected FiscalYearAssessmentCalculator $fiscal_year_calculator,
    ) {}

    /**
     * Calculate assessments for an ordered chain of contexts, threading the in-memory result
     * of each fiscal year forward as the `previousAssessment` of the next.
     *
     * The chain must hold every year a cap baseline depends on, baseline years included, so
     * the caller (`PropertyTaxCalculationService`) adds the paid or already-billed years that
     * precede the debt. A result is only threaded into the immediately following fiscal year:
     * across a gap in the chain the next year gets no previous assessment, so no cap applies
     * to it, as in v0.1's `Liquidacion::liquidacion_anterior()`.
     *
     * Contexts must arrive in strictly ascending fiscal-year order and belong to one property.
     *
     * @param  array<CalculationContext>  $contexts
     * @return array<AssessmentCalculationResult>
     *
     * @throws PropertyTaxCalculationException
     */
    public function calculate(array $contexts): array
    {
        $this->assertValidChain($contexts);

        $results = [];
        $previousResult = null;

        foreach ($contexts as $context) {
            if ($context->previousAssessment === null && $this->isPreviousYear($previousResult, $context)) {
                $context = new CalculationContext(
                    record: $context->record,
                    statute: $context->statute,
                    concepts: $context->concepts,
                    interestEnabled: $context->interestEnabled,
                    incentiveDiscountEnabled: $context->incentiveDiscountEnabled,
                    interestDiscountEnabled: $context->interestDiscountEnabled,
                    incentiveDiscount: $context->incentiveDiscount,
                    interestDiscount: $context->interestDiscount,
                    interestCalculator: $context->interestCalculator,
                    now: $context->now,
                    to: $context->to,
                    previousAssessment: $previousResult
                );
            }

            $results[] = $previousResult = $this->fiscal_year_calculator->calculate($context);
        }

        return array_values($results);
    }

    protected function isPreviousYear(?AssessmentCalculationResult $previousResult, CalculationContext $context): bool
    {
        return $previousResult !== null
            && (int) $previousResult->context->record->fiscal_year === (int) $context->record->fiscal_year - 1;
    }

    /**
     * Guard against a wrong cap baseline: out-of-order or repeated years, or records of different properties.
     *
     * @param  array<CalculationContext>  $contexts
     *
     * @throws PropertyTaxCalculationException
     */
    protected function assertValidChain(array $contexts): void
    {
        $previousYear = null;
        $propertyId = null;

        foreach ($contexts as $context) {
            $year = (int) $context->record->fiscal_year;

            if ($previousYear !== null && $year <= $previousYear) {
                throw new PropertyTaxCalculationException(
                    'exceptions.private.treasury.calculation_years_not_ascending',
                    ['fiscal_year' => $year, 'previous_year' => $previousYear]
                );
            }

            $recordPropertyId = $context->record->property_id;

            if ($recordPropertyId !== null) {
                if ($propertyId !== null && $recordPropertyId !== $propertyId) {
                    throw new PropertyTaxCalculationException(
                        'exceptions.private.treasury.calculation_mixed_properties',
                        ['fiscal_year' => $year]
                    );
                }

                $propertyId = $recordPropertyId;
            }

            $previousYear = $year;
        }
    }
}
