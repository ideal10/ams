<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use Illuminate\Support\Collection;
use Money\Money;

readonly class AssessmentCalculationResult
{
    /**
     * @param  array<int, DetailCalculationResult>  $details
     */
    public function __construct(
        public CalculationContext $context,
        public array $details,
        public Money $totalValue,
        public Money $totalIncentiveDiscount,
        public Money $totalInterest,
        public Money $totalInterestDiscount,
        public Money $total,
    ) {}

    public function toModel(): Assessment
    {
        $record = $this->context->record;
        $assessment = new Assessment;
        $assessment->record_id = $record->id;
        $assessment->fiscal_year = $record->fiscal_year;
        $assessment->statute_id = $this->context->statute->id;
        $assessment->days_of_delay = $this->context->daysOfDelay();
        $assessment->incentive_discount_id = $this->context->incentiveDiscount?->id;
        $assessment->interest_discount_id = $this->context->interestDiscount?->id;
        $assessment->total_value = $this->totalValue;
        $assessment->total_incentive_discount = $this->totalIncentiveDiscount;
        $assessment->total_interest = $this->totalInterest;
        $assessment->total_interest_discount = $this->totalInterestDiscount;
        $assessment->total = $this->total;

        $assessment->setRelation('record', $record);
        $assessment->setRelation('statute', $this->context->statute);
        $assessment->setRelation('incentive_discount', $this->context->incentiveDiscount);
        $assessment->setRelation('interest_discount', $this->context->interestDiscount);
        $assessment->setRelation(
            'details',
            new Collection(array_map(
                fn (DetailCalculationResult $detail): mixed => $detail->toModel($assessment),
                $this->details,
            )),
        );

        return $assessment;
    }
}
