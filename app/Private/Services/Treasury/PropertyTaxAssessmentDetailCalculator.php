<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;

// TODO: Implement `applyCap()` to enforce maximum tax limits where applicable.

/**
 * Property Tax Assessment Detail Calculator
 *
 * This service class is responsible for calculating the details of a property tax assessment
 * based on a specific tax rate setting and the overall assessment settings. It handles the
 * calculation of the tax amount, including any applicable discounts and interest, and prepares
 * the result for saving to the database.
 */
class PropertyTaxAssessmentDetailCalculator
{
    protected bool $calculated = false;
    protected AssessmentDetail $result;

    public function __construct(
        protected RateSetting $rate_setting,
        protected Assessment $assessment,
        protected PropertyTaxAssessmentCalculatorSettings $settings,
        AssessmentDetail $result = new AssessmentDetail,
    ) {
        $this->result = $result;
        $this->result->type = $this->rate_setting->type;
        $this->result->rate_id = $this->rate_setting->id;
        $this->result->setRelation('rate', $this->rate_setting);
        $this->result->setRelation('assessment', $this->assessment);
    }

    public function getResult(): AssessmentDetail
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Call calculate() before getResult().');
        }

        return $this->result;
    }

    public function calculateDiscounted(): float
    {
        $amount = $this->getBaseAmount();

        $this->result->value = ($this->rate_setting->value * $amount)
            / ($this->rate_setting->divisor ?? 1.0);

        if ($this->rate_setting->has_incentive_discount) {
            $this->calculateIncentiveDiscount();
        }

        return $this->applyMinValue(
            $this->result->value - ($this->result->incentive_discount ?? 0.0)
        );
    }

    public function calculate(): static
    {
        $discounted_value = $this->calculateDiscounted();

        if ($this->rate_setting->has_interest) {
            $this->calculateInterest();

            if ($this->rate_setting->has_interest_discount) {
                $this->calculateInterestDiscount();
            }
        }

        $discounted_interest = ($this->result->interest ?? 0.0)
            - ($this->result->interest_discount ?? 0.0);

        $this->result->total = $discounted_value + $discounted_interest;

        $this->calculated = true;

        return $this;
    }

    public function save(Assessment $assessment): static
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Call calculate() before save().');
        }

        $this->result->assessment_id = $assessment->id;
        $this->result->save();

        return $this;
    }

    protected function getBaseAmount(): float
    {
        if ($this->rate_setting->parent !== null) {
            return $this->calculateParent($this->rate_setting->parent);
        }

        return $this->settings->getRecord()->appraisal_value;
    }

    protected function calculateParent(RateSetting $parent): float
    {
        $calculator = new self($parent, $this->assessment, clone $this->settings);
        return $calculator->calculateDiscounted();
    }

    protected function calculateIncentiveDiscount(): void
    {
        if ($this->settings->isIncentiveDiscountEnabled() &&
            $incentive_discount = $this->settings->getIncentiveDiscount()
        ) {
            $this->result->incentive_discount =
                ($incentive_discount->value * $this->result->value) / 100.0;
        }
    }

    protected function calculateInterest(): void
    {
        if ($this->settings->isInterestEnabled() &&
            $interest_calculator = $this->settings->getInterestCalculator()
        ) {
            $this->result->interest = $interest_calculator->calculate($this->result->value);
        }
    }

    protected function calculateInterestDiscount(): void
    {
        if ($this->settings->isInterestEnabled() &&
            $this->settings->isInterestDiscountEnabled() &&
            $interest_discount = $this->settings->getInterestDiscount()
        ) {
            $this->result->interest_discount =
                ($interest_discount->value * ($this->result->interest ?? 0.0)) / 100.0;
        }
    }

    protected function applyMinValue(float $discounted_value): float
    {
        if ($this->rate_setting->min_value !== null &&
            $discounted_value <= $this->rate_setting->min_value
        ) {
            $discounted_value = (float) $this->rate_setting->min_value;
            $this->result->value = $discounted_value + ($this->result->incentive_discount ?? 0.0);
        }

        return $discounted_value;
    }
}
