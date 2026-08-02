<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\RateCap;
use App\Private\Models\Treasury\PropertyTax\RateSetting;

readonly class DetailCalculationResult
{
    public function __construct(
        public RateSetting $rateSetting,
        public array $appliedCaps,
        public string $type,
        public float $grossValue,
        public float $value,
        public ?float $incentiveDiscount,
        public float $netValue,
        public ?float $interest,
        public ?float $interestDiscount,
        public float $total,
    ) {}

    public function toModel(?Assessment $assessment = null): AssessmentDetail
    {
        $detail = new AssessmentDetail;
        $detail->type = $this->type;
        $detail->gross_value = $this->grossValue;
        $detail->value = $this->value;
        $detail->incentive_discount = $this->incentiveDiscount;
        $detail->net_value = $this->netValue;
        $detail->interest = $this->interest;
        $detail->interest_discount = $this->interestDiscount;
        $detail->total = $this->total;
        $detail->applied_caps = collect($this->appliedCaps)
            ->map(fn (RateCap $cap): array => ['type' => $cap->type->value, 'values' => $cap->values])
            ->all();

        $detail->rate()->associate($this->rateSetting);

        if ($assessment !== null) {
            $detail->assessment()->associate($assessment);
        }

        return $detail;
    }
}
