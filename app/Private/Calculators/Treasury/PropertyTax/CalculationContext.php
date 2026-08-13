<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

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
     * @param  AssessmentCalculationResult|Assessment|null  $previousAssessment  The in-memory result for the immediately preceding fiscal year, threaded forward by PropertyTaxCalculator as it processes years in order. For the first fiscal year being calculated, this will hold the most recent previous assessment persisted in the DB, preferring paid assessments.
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
    ) {}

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
