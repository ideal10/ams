<?php

namespace App\Organization\Services\Treasury;

class PropertyTaxAssessmentDetailCalculator
{
    public function __construct(
        protected PropertyTaxInterestCalculator $interest_calculator,
        protected PropertyTaxDiscountCalculator $discount_calculator
    ) {}

    public function calculate(): array
    {
        //
    }
}
