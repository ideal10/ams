<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Support\Money\MoneyFactory;
use Money\Money;

class AssessmentDetailCalculator
{
    public function calculate(RateSetting $rate_setting, CalculationContext $context): DetailCalculationResult
    {
        $gross_value = $this->calculateValue($rate_setting, $context);

        $value = $gross_value;
        $applied_caps = [];

        foreach ($rate_setting->caps as $cap) {
            $callable = $cap->type->callable();
            if ($callable($value, $cap->values, $rate_setting, $context)) {
                $applied_caps[] = $cap;
            }
        }

        $incentive_discount = $this->calculateIncentiveDiscount($rate_setting, $context, $value);
        $net_value = $this->applyMinValue($rate_setting, $value, $incentive_discount);

        $interest = $this->calculateInterest($rate_setting, $context, $net_value);
        $interest_discount = $this->calculateInterestDiscount($rate_setting, $context, $interest);
        $discounted_interest = ($interest ?? MoneyFactory::zero())->subtract($interest_discount ?? MoneyFactory::zero());

        return new DetailCalculationResult(
            rateSetting: $rate_setting,
            appliedCaps: $applied_caps,
            type: $rate_setting->type,
            grossValue: $gross_value,
            value: $value,
            incentiveDiscount: $incentive_discount,
            netValue: $net_value,
            interest: $interest,
            interestDiscount: $interest_discount,
            total: $net_value->add($discounted_interest),
        );
    }

    public function calculateDiscounted(RateSetting $rate_setting, CalculationContext $context): Money
    {
        $value = $this->calculateValue($rate_setting, $context);

        foreach ($rate_setting->caps as $cap) {
            $callable = $cap->type->callable();
            $callable($value, $cap->values, $rate_setting, $context);
        }

        $incentive_discount = $this->calculateIncentiveDiscount($rate_setting, $context, $value);

        return $this->applyMinValue($rate_setting, $value, $incentive_discount);
    }

    protected function calculateValue(RateSetting $rate_setting, CalculationContext $context): Money
    {
        $amount = $this->getBaseAmount($rate_setting, $context);
        $divisor = (float) ($rate_setting->divisor ?? 1.0);

        if ($divisor === 0.0) {
            throw new PropertyTaxCalculationException(
                "Rate setting of type '{$rate_setting->type}' has a zero divisor.",
                'exceptions.org.treasury.zero_rate_setting_divisor'
            );
        }

        return $amount
            ->multiply((string) $rate_setting->value, Money::ROUND_HALF_UP)
            ->divide((string) $rate_setting->divisor, Money::ROUND_HALF_UP);
    }

    protected function getBaseAmount(RateSetting $rate_setting, CalculationContext $context): Money
    {
        if ($rate_setting->parent !== null) {
            return $this->calculateDiscounted($rate_setting->parent, $context);
        }

        if ($rate_setting->parent_rate_type !== null) {
            $parent_rate_setting = collect($context->rateSettings)
                ->firstWhere('type', $rate_setting->parent_rate_type);

            if ($parent_rate_setting instanceof RateSetting) {
                return $this->calculateDiscounted($parent_rate_setting, $context);
            }
        }

        return $context->record->appraisal_value;
    }

    protected function calculateIncentiveDiscount(
        RateSetting $rate_setting,
        CalculationContext $context,
        Money $value,
    ): ?Money {
        if (! $rate_setting->has_incentive_discount ||
            ! $context->incentiveDiscountEnabled ||
            $context->incentiveDiscount === null
        ) {
            return null;
        }

        return $value
            ->multiply((string) $context->incentiveDiscount->value, Money::ROUND_HALF_UP)
            ->divide(100, Money::ROUND_HALF_UP);
    }

    protected function calculateInterest(
        RateSetting $rate_setting,
        CalculationContext $context,
        Money $net_value,
    ): ?Money {
        if (! $rate_setting->has_interest ||
            ! $context->interestEnabled ||
            $context->interestCalculator === null
        ) {
            return null;
        }

        return $context->interestCalculator->calculate($net_value);
    }

    protected function calculateInterestDiscount(
        RateSetting $rate_setting,
        CalculationContext $context,
        ?Money $interest,
    ): ?Money {
        if (! $rate_setting->has_interest_discount ||
            ! $context->interestEnabled ||
            ! $context->interestDiscountEnabled ||
            $context->interestDiscount === null
        ) {
            return null;
        }

        return ($interest ?? MoneyFactory::zero())
            ->multiply((string) $context->interestDiscount->value, Money::ROUND_HALF_UP)
            ->divide(100, Money::ROUND_HALF_UP);
    }

    protected function applyMinValue(RateSetting $rate_setting, Money $value, ?Money $incentive_discount): Money
    {
        $net = $value->subtract($incentive_discount ?? MoneyFactory::zero());

        if ($rate_setting->min_value !== null && $net->lessThanOrEqual($rate_setting->min_value)) {
            return $rate_setting->min_value;
        }

        return $net;
    }
}
