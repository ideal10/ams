<?php

namespace App\Organization\Callables\Treasury;

use App\Organization\Models\Treasury\PropertyTaxAssessmentDetail;

class PropertyTaxRateCapCallables
{
    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail.
     *
     * @param array<float> $values The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentage(float $value, array $values, PropertyTaxAssessmentDetail $detail): float
    {
        $prevDetail = $detail->getPreviousDetail();

        $capAmount = $prevDetail
            ? $prevDetail->total * ($values[0] / 100)
            : $value;

        return $value > $capAmount ? $capAmount : $value;
    }
}
