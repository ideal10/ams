<?php

namespace App\Private\Callables\Treasury\PropertyTax;

use App\Private\Calculators\Treasury\PropertyTax\AssessmentCalculationResult;
use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\DetailCalculationResult;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use Money\Money;

class RateCapCallables
{
    /**
     * Resolve the PropertyRecord from a previous assessment (in-memory or persisted).
     */
    protected static function getPrevRecord(CalculationContext $context): ?PropertyRecord
    {
        if ($context->previousAssessment === null) {
            return null;
        }

        if ($context->previousAssessment instanceof AssessmentCalculationResult) {
            return $context->previousAssessment->context->record;
        }

        /** @var Assessment $assessment */
        $assessment = $context->previousAssessment;

        return $assessment->record;
    }

    /**
     * Return true when the property gained new construction (built_area was 0, now positive).
     * The cap should not apply to newly constructed properties.
     */
    protected static function isNewConstruction(CalculationContext $context): bool
    {
        $prevRecord = static::getPrevRecord($context);

        if ($prevRecord === null) {
            return false;
        }

        return ($prevRecord->built_area == 0 || $prevRecord->built_area === null)
            && ($context->record->built_area ?? 0) > 0;
    }

    protected static function getPrevDetailTotal(RateSetting $rateSetting, CalculationContext $context): Money|false
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        /** @var AssessmentDetail|DetailCalculationResult|null $prevDetail */
        $prevDetail = collect($context->previousAssessment->details)
            ->first(fn (AssessmentDetail|DetailCalculationResult $d) => $d->type === $rateSetting->type);

        if ($prevDetail === null) {
            return false;
        }

        return $prevDetail->total;
    }

    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail.
     *
     * @param  array<string|int,float>  $values  The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentage(Money &$value, array $values, RateSetting $rateSetting, CalculationContext $context): bool
    {
        $prevDetailTotal = static::getPrevDetailTotal($rateSetting, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! $prevDetailTotal) {
            return false;
        }

        $capAmount = $prevDetailTotal->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP);

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail, plus the amount of the previous detail.
     *
     * @param  array<float>  $values  The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentageIncrease(Money &$value, array $values, RateSetting $rateSetting, CalculationContext $context): bool
    {
        $prevDetailTotal = static::getPrevDetailTotal($rateSetting, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! $prevDetailTotal) {
            return false;
        }

        $capAmount = $prevDetailTotal->add(
            $prevDetailTotal->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP)
        );

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Law 44 of 1990 rate cap.
     *
     * Caps the assessed value to the previous year's total plus a percentage increase.
     * Skipped when: no prior assessment exists, or the property is newly constructed
     * (built_area changed from zero to positive between years).
     *
     * @param  array<float>  $values  $values[0] is the allowed percentage increase (e.g. 80 for 80%).
     */
    public static function law44of1990(Money &$value, array $values, RateSetting $rateSetting, CalculationContext $context): bool
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        if (static::isNewConstruction($context)) {
            return false;
        }

        $prevDetailTotal = static::getPrevDetailTotal($rateSetting, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! $prevDetailTotal) {
            return false;
        }

        $capAmount = $prevDetailTotal->add(
            $prevDetailTotal->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP)
        );

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Law 1995 of 2019 rate cap.
     *
     * Extension of law44of1990. Same cap arithmetic but skipped additionally when the
     * property's economic destination is 'R' (residential) or 'S' (social interest housing).
     * law44of1990 has priority and must be applied first via a lower priority value on the RateCap.
     *
     * @param  array<float>  $values  $values[0] is the allowed percentage increase (e.g. 80 for 80%).
     */
    public static function law1995of2019(Money &$value, array $values, RateSetting $rateSetting, CalculationContext $context): bool
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        if (in_array($context->record->economic_destination_code, ['R', 'S'], true)) {
            return false;
        }

        if (static::isNewConstruction($context)) {
            return false;
        }

        $prevDetailTotal = static::getPrevDetailTotal($rateSetting, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! $prevDetailTotal) {
            return false;
        }

        $capAmount = $prevDetailTotal->add(
            $prevDetailTotal->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP)
        );

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }
}
