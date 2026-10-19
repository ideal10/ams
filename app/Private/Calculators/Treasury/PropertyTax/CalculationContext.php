<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;

readonly class CalculationContext
{
    /**
     * @param  array<int, Concept>  $concepts  Each element carries its per-record resolved rate in ->resolvedRate.
     * @param  AssessmentCalculationResult|Assessment|null  $previousAssessment  The assessment of the immediately preceding fiscal year (`fiscal_year - 1`), threaded forward by PropertyTaxCalculator as it processes the consecutive years of the chain. Null when the property has no record for that year. A previous assessment of any other year is rejected.
     */
    public function __construct(
        public PropertyRecord $record,
        public Statute $statute,
        public array $concepts,
        public bool $interestEnabled,
        public bool $incentiveDiscountEnabled,
        public bool $interestDiscountEnabled,
        public ?IncentiveDiscount $incentiveDiscount,
        public ?InterestDiscount $interestDiscount,
        public ?LateInterestCalculator $interestCalculator,
        public CarbonInterface $now,
        public ?CarbonInterface $to,
        public Assessment|AssessmentCalculationResult|null $previousAssessment = null,
    ) {
        if ($previousAssessment !== null) {
            $previousYear = $previousAssessment instanceof Assessment
                ? (int) $previousAssessment->fiscal_year
                : (int) $previousAssessment->context->record->fiscal_year;

            if ($previousYear !== (int) $record->fiscal_year - 1) {
                throw new PropertyTaxCalculationException(
                    'exceptions.private.treasury.calculation_previous_year_mismatch',
                    ['fiscal_year' => $record->fiscal_year, 'previous_year' => $previousYear]
                );
            }
        }
    }

    public function daysOfDelay(): ?float
    {
        if (! $this->interestEnabled) {
            return null;
        }

        return $this->interestCalculator?->getDaysOfDelay();
    }

    public function findResolvedConcept(?int $concept_id): ?Concept
    {
        if ($concept_id === null) {
            return null;
        }

        return collect($this->concepts)->first(fn (Concept $c) => $c->id === $concept_id);
    }
}
