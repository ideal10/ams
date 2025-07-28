<?php

namespace App\Organization\Services\Treasury;

use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting;
use App\Organization\Models\Treasury\PropertyTaxAssessmentDetail;

class PropertyTaxAssessmentDetailCalculator
{
    protected PropertyTaxAssessmentDetail $result;

    public function __construct(
        protected PropertyTaxRateSetting $rate_setting,
        protected PropertyTaxAssessmentCalculatorSettings $settings,
    ) {
        $this->result = new PropertyTaxAssessmentDetail;
    }

    protected function calculateParent(PropertyTaxRateSetting $parent): float
    {
        $calculator = new self($parent, $this->settings);

        $result = $calculator->calculate();

        return $result->total;
    }

    protected function calculateIncentiveDiscount(): void
    {
        if ($this->settings->isIncentiveDiscountEnabled() && $incentive_discount = $this->settings->
                getIncentiveDiscount()) {
            $this->result->incentive_discount = ($incentive_discount->value * $this->result->value) / 100.0;
        }
    }

    protected function calculateInterest(): void
    {
        if ($this->settings->isInterestEnabled() && $interest_calculator = $this->settings
                ->getInterestCalculator()) {
            $this->result->interest = $interest_calculator->calculate($this->result->value);
        }
    }

    protected function calculateInterestDiscount(): void
    {
        if ($this->settings->isInterestEnabled() &&
            $this->settings->isInterestDiscountEnabled() &&
            $interest_discount = $this->settings->getInterestDiscount()
        ) {
            $this->result->interest_discount = ($interest_discount->value * $this->result->interest) / 100.0;
        }
    }

    public function calculate(): PropertyTaxAssessmentDetail
    {
        $amount = $this->settings->getRecord()->appraisal_value;

        if ($this->rate_setting->parent !== null) {
            $amount = $this->calculateParent($this->rate_setting->parent);
        }

        /** @var float */
        $this->result->value = ($this->rate_setting->value * $amount)
            / ($this->rate_setting->divisor ?? 1.0);

        $this->calculateIncentiveDiscount();

        $discounted_value = $this->result->value - $this->result->incentive_discount;

        // Apply min result value taking into account the incentive discount
        $this->result->value = $this->rate_setting->min_value === null ||
            $discounted_value > $this->rate_setting->min_value
            ? $this->result->value
            : $this->rate_setting->min_value;

        $this->calculateInterest();
        $this->calculateInterestDiscount();

        $discounted_interest = $this->result->interest - $this->result->interest_discount;

        $this->result->total = $discounted_value + $discounted_interest;

        return $this->result;
    }
}
