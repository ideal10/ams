<?php

namespace App\Private\Calculators\Treasury\PropertyTax;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Support\Money\MoneyFactory;
use Money\Money;

class AssessmentDetailCalculator
{
    public function calculate(Concept $concept, CalculationContext $context): DetailCalculationResult
    {
        $resolved_rate = $concept->requireResolvedRate();
        $gross_value = $this->calculateValue($concept, $context, $resolved_rate);

        $value = $gross_value;
        $applied_caps = [];

        foreach ($concept->caps as $cap) {
            $callable = $cap->type->callable();
            if ($callable($value, $cap->values, $concept, $context)) {
                $applied_caps[] = $cap;
            }
        }

        $incentive_discount = $this->calculateIncentiveDiscount($concept, $context, $value);
        $net_value = $this->applyMinValue($concept, $value, $incentive_discount);

        $interest = $this->calculateInterest($concept, $context, $net_value);
        $interest_discount = $this->calculateInterestDiscount($concept, $context, $interest);
        $discounted_interest = ($interest ?? MoneyFactory::zero())->subtract($interest_discount ?? MoneyFactory::zero());

        return new DetailCalculationResult(
            conceptRate: $resolved_rate,
            appliedCaps: $applied_caps,
            type: $concept->type,
            grossValue: $gross_value,
            value: $value,
            incentiveDiscount: $incentive_discount,
            netValue: $net_value,
            interest: $interest,
            interestDiscount: $interest_discount,
            total: $net_value->add($discounted_interest),
        );
    }

    public function calculateDiscounted(Concept $concept, CalculationContext $context): Money
    {
        $value = $this->calculateValue($concept, $context, $concept->requireResolvedRate());

        foreach ($concept->caps as $cap) {
            $callable = $cap->type->callable();
            $callable($value, $cap->values, $concept, $context);
        }

        $incentive_discount = $this->calculateIncentiveDiscount($concept, $context, $value);

        return $this->applyMinValue($concept, $value, $incentive_discount);
    }

    protected function calculateValue(Concept $concept, CalculationContext $context, ConceptRate $resolved): Money
    {
        $amount = $this->getBaseAmount($concept, $context);
        $divisor = (float) ($resolved->divisor ?? 1.0);

        if ($divisor === 0.0) {
            throw new PropertyTaxCalculationException(
                'exceptions.private.treasury.zero_concept_divisor',
                ['type' => $concept->type]
            );
        }

        return $this->roundForStatute(
            $amount
                ->multiply((string) $resolved->value, Money::ROUND_HALF_UP)
                ->divide((string) $resolved->divisor, Money::ROUND_HALF_UP),
            $context,
        );
    }

    /**
     * Statutes with `round_to_thousands` bill every computed amount (value, incentive discount,
     * interest discount) to the nearest thousand pesos, half up, as v0.1 did.
     */
    protected function roundForStatute(Money $amount, CalculationContext $context): Money
    {
        if (! $context->statute->round_to_thousands) {
            return $amount;
        }

        $thousandPesos = 100_000; // minor units (centavos)

        return $amount->divide($thousandPesos, Money::ROUND_HALF_UP)->multiply($thousandPesos);
    }

    protected function getBaseAmount(Concept $concept, CalculationContext $context): Money
    {
        if ($concept->parent_concept_id !== null) {
            $parent = $context->findResolvedConcept($concept->parent_concept_id);

            if ($parent === null) {
                $bare_parent = $concept->parent;

                if ($bare_parent !== null) {
                    $matching_rates = $bare_parent->rates()
                        ->inYearRange((int) $context->record->fiscal_year)
                        ->get();

                    if ($matching_rates->count() > 1) {
                        throw new PropertyTaxCalculationException(
                            'exceptions.private.treasury.multiple_applicable_concepts',
                            ['type' => $bare_parent->type, 'fiscal_year' => $context->record->fiscal_year]
                        );
                    }

                    if ($matching_rates->count() === 1) {
                        $parent = $bare_parent->withResolvedRate($matching_rates->first());
                    }
                }
            }

            if ($parent !== null) {
                return $this->calculateDiscounted($parent, $context);
            }
        }

        if ($concept->parent_concept_type !== null) {
            $parent_concept = collect($context->concepts)
                ->firstWhere('type', $concept->parent_concept_type);

            if ($parent_concept instanceof Concept) {
                return $this->calculateDiscounted($parent_concept, $context);
            }
        }

        return $context->record->appraisal_value;
    }

    protected function calculateIncentiveDiscount(
        Concept $concept,
        CalculationContext $context,
        Money $value,
    ): ?Money {
        if (! $concept->has_incentive_discount ||
            ! $context->incentiveDiscountEnabled ||
            $context->incentiveDiscount === null
        ) {
            return null;
        }

        return $this->roundForStatute(
            $value
                ->multiply((string) $context->incentiveDiscount->value, Money::ROUND_HALF_UP)
                ->divide(100, Money::ROUND_HALF_UP),
            $context,
        );
    }

    protected function calculateInterest(
        Concept $concept,
        CalculationContext $context,
        Money $net_value,
    ): ?Money {
        if (! $concept->has_interest ||
            ! $context->interestEnabled ||
            $context->interestCalculator === null
        ) {
            return null;
        }

        return $context->interestCalculator->calculate($net_value);
    }

    protected function calculateInterestDiscount(
        Concept $concept,
        CalculationContext $context,
        ?Money $interest,
    ): ?Money {
        if (! $concept->has_interest_discount ||
            ! $context->interestEnabled ||
            ! $context->interestDiscountEnabled ||
            $context->interestDiscount === null
        ) {
            return null;
        }

        return $this->roundForStatute(
            ($interest ?? MoneyFactory::zero())
                ->multiply((string) $context->interestDiscount->value, Money::ROUND_HALF_UP)
                ->divide(100, Money::ROUND_HALF_UP),
            $context,
        );
    }

    protected function applyMinValue(Concept $concept, Money $value, ?Money $incentive_discount): Money
    {
        $net = $value->subtract($incentive_discount ?? MoneyFactory::zero());

        if ($concept->min_value !== null && $net->lessThanOrEqual($concept->min_value)) {
            return $concept->min_value;
        }

        return $net;
    }
}
