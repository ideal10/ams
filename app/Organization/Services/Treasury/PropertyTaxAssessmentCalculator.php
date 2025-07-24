<?php

namespace App\Organization\Services\Treasury;

class PropertyTaxAssessmentCalculator
{
    public function calculate(float $propertyValue, float $taxRate): float
    {
        return $propertyValue * $taxRate;
    }
}
