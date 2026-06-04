<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\RateSetting;

class AssessmentDetailCalculator
{
    public function calculate(RateSetting $rate_setting, CalculationContext $context): DetailCalculationResult
    {
        $value = $this->calculateValue($rate_setting, $context);
        $incentive_discount = $this->calculateIncentiveDiscount($rate_setting, $context, $value);
        $discounted_value = $this->applyMinValue($rate_setting, $value, $incentive_discount);
        $value = $discounted_value + ($incentive_discount ?? 0.0);
        $interest = $this->calculateInterest($rate_setting, $context, $value);
        $interest_discount = $this->calculateInterestDiscount($rate_setting, $context, $interest);
        $discounted_interest = ($interest ?? 0.0) - ($interest_discount ?? 0.0);

        return new DetailCalculationResult(
            rateSetting: $rate_setting,
            type: $rate_setting->type,
            value: $value,
            incentiveDiscount: $incentive_discount,
            interest: $interest,
            interestDiscount: $interest_discount,
            total: $discounted_value + $discounted_interest,
        );
    }

    public function calculateDiscounted(RateSetting $rate_setting, CalculationContext $context): float
    {
        $value = $this->calculateValue($rate_setting, $context);
        $incentive_discount = $this->calculateIncentiveDiscount($rate_setting, $context, $value);

        return $this->applyMinValue($rate_setting, $value, $incentive_discount);
    }

    protected function calculateValue(RateSetting $rate_setting, CalculationContext $context): float
    {
        $amount = $this->getBaseAmount($rate_setting, $context);

        return ($rate_setting->value * $amount) / ($rate_setting->divisor ?? 1.0);
    }

    protected function getBaseAmount(RateSetting $rate_setting, CalculationContext $context): float
    {
        if ($rate_setting->parent !== null) {
            return $this->calculateDiscounted($rate_setting->parent, $context);
        }

        return $context->record->appraisal_value;
    }

    protected function calculateIncentiveDiscount(
        RateSetting $rate_setting,
        CalculationContext $context,
        float $value,
    ): ?float {
        if (! $rate_setting->has_incentive_discount ||
            ! $context->incentiveDiscountEnabled ||
            $context->incentiveDiscount === null
        ) {
            return null;
        }

        return ($context->incentiveDiscount->value * $value) / 100.0;
    }

    protected function calculateInterest(
        RateSetting $rate_setting,
        CalculationContext $context,
        float $value,
    ): ?float {
        if (! $rate_setting->has_interest ||
            ! $context->interestEnabled ||
            $context->interestCalculator === null
        ) {
            return null;
        }

        return $context->interestCalculator->calculate($value);
    }

    protected function calculateInterestDiscount(
        RateSetting $rate_setting,
        CalculationContext $context,
        ?float $interest,
    ): ?float {
        if (! $rate_setting->has_interest_discount ||
            ! $context->interestEnabled ||
            ! $context->interestDiscountEnabled ||
            $context->interestDiscount === null
        ) {
            return null;
        }

        return ($context->interestDiscount->value * ($interest ?? 0.0)) / 100.0;
    }

    protected function applyMinValue(RateSetting $rate_setting, float $value, ?float $incentive_discount): float
    {
        $discounted_value = $value - ($incentive_discount ?? 0.0);

        if ($rate_setting->min_value !== null && $discounted_value <= $rate_setting->min_value) {
            return (float) $rate_setting->min_value;
        }

        return $discounted_value;
    }
}
