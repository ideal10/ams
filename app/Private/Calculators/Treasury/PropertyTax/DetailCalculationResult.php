<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptCap;
use Money\Money;

readonly class DetailCalculationResult
{
    public function __construct(
        public Concept $concept,
        public array $appliedCaps,
        public string $type,
        public Money $grossValue,
        public Money $value,
        public ?Money $incentiveDiscount,
        public Money $netValue,
        public ?Money $interest,
        public ?Money $interestDiscount,
        public Money $total,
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
            ->map(fn (ConceptCap $cap): array => ['type' => $cap->type->value, 'label' => $cap->type->label(), 'values' => $cap->values])
            ->all();

        $detail->concept()->associate($this->concept);

        if ($assessment !== null) {
            $detail->assessment()->associate($assessment);
        }

        return $detail;
    }
}
