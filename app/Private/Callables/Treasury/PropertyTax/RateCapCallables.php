<?php

namespace App\Private\Callables\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;

class RateCapCallables
{
    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail.
     *
     * @param array<float> $values The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentage(float $value, array $values, AssessmentDetail $detail): float
    {
        $prevDetail = $detail->getPreviousDetail();

        if ($prevDetail === null) {
            return $value;
        }

        $capAmount = $prevDetail->total * ($values[0] / 100);

        return min($value, $capAmount);
    }
}
