<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\RateSetting;

readonly class DetailCalculationResult
{
    public function __construct(
        public RateSetting $rateSetting,
        public string $type,
        public float $value,
        public ?float $incentiveDiscount,
        public ?float $interest,
        public ?float $interestDiscount,
        public float $total,
    ) {}

    public function toModel(?Assessment $assessment = null): AssessmentDetail
    {
        $detail = new AssessmentDetail;
        $detail->type = $this->type;
        $detail->rate_id = $this->rateSetting->id;
        $detail->value = $this->value;
        $detail->incentive_discount = $this->incentiveDiscount;
        $detail->interest = $this->interest;
        $detail->interest_discount = $this->interestDiscount;
        $detail->total = $this->total;

        $detail->setRelation('rate', $this->rateSetting);

        if ($assessment !== null) {
            $detail->assessment_id = $assessment->id;
            $detail->setRelation('assessment', $assessment);
        }

        return $detail;
    }
}
