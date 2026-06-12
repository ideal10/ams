<?php

namespace App\Private\Callables\Treasury\PropertyTax;

use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\DetailCalculationResult;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\RateSetting;

class RateCapCallables
{
    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail.
     *
     * @param array<float> $values The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentage(float $value, array $values, PropertyRecord $record, RateSetting $rateSetting, CalculationContext $context): float
    {
        if ($context->previousResult === null) {
            return $value;
        }

        $prevDetail = collect($context->previousResult->details)
            ->first(fn (DetailCalculationResult $d): bool => $d->type === $rateSetting->type);


        if ($prevDetail === null) {
            return $value;
        }

        $capAmount = $prevDetail->total * ($values[0] / 100);

        return min($value, $capAmount);
    }
}
