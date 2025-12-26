<?php

namespace App\Organization\Services\Treasury;

use App\Organization\Models\Treasury\PropertyTaxAssessment;
use App\Organization\Models\Treasury\Settings\PropertyTaxRateSetting;
use App\Organization\Models\Treasury\PropertyTaxAssessmentDetail;

class PropertyTaxAssessmentDetailCalculator
{
    protected bool $calculated = false;
    protected PropertyTaxAssessmentDetail $result;

    public function __construct(
        protected PropertyTaxRateSetting $rate_setting,
        protected PropertyTaxAssessment $assessment,
        protected PropertyTaxAssessmentCalculatorSettings $settings
    ) {
        $this->result = new PropertyTaxAssessmentDetail;
        $this->result->rate_id = $this->rate_setting->id;
        $this->result->rate = $this->rate_setting;
        $this->result->assessment = $this->assessment;
    }

    public function getResult(): PropertyTaxAssessmentDetail
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Calculator result not calculated yet. Make sure to call calculate() before getResult().');
        }

        return $this->result;
    }

    protected function calculateParent(PropertyTaxRateSetting $parent): float
    {
        $settings = clone $this->settings;
        $calculator = new self($parent, $this->assessment, $settings);

        return $calculator->calculateDiscounted();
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

    protected function getBaseAmount(): float
    {
        if ($this->rate_setting->parent !== null) {
            return $this->calculateParent($this->rate_setting->parent);
        }

        return $this->settings->getRecord()->appraisal_value;
    }

    public function calculateDiscounted(): float
    {
        $amount = $this->getBaseAmount();

        /** @var float */
        $this->result->value = ($this->rate_setting->value * $amount)
            / ($this->rate_setting->divisor ?? 1.0);

        if ($this->rate_setting->has_incentive_discount) {
            $this->calculateIncentiveDiscount();
        }

        $discounted_value = $this->result->value - $this->result->incentive_discount;

        // Apply min result value taking into account the incentive discount
        $this->result->value = $this->rate_setting->min_value === null ||
            $discounted_value > $this->rate_setting->min_value
            ? $this->result->value
            : $this->rate_setting->min_value;

        return $discounted_value;
    }

    public function applyCap(float $value): float
    {
        return $value;
    }

    public function calculate(): void
    {
        $discounted_value = $this->calculateDiscounted();

        if ($this->rate_setting->has_interest) {
            $this->calculateInterest();

            if ($this->rate_setting->has_interest_discount) {
                $this->calculateInterestDiscount();
            }
        }

        $discounted_interest = $this->result->interest - $this->result->interest_discount;

        $this->result->total = $discounted_value + $discounted_interest;

        $this->calculated = true;
    }

    public function save(PropertyTaxAssessment $assessment): void
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Calculator result not calculated yet. Make sure to call calculate() before before save().');
        }

        $this->result->assessment_id = $assessment->id;

        $this->result->save();
    }
}
