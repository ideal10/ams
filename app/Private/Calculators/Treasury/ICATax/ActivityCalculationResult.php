<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\DeclarationActivityDetail;
use Money\Money;

readonly class ActivityCalculationResult
{
    public function __construct(
        public ActivityInput $input,
        public Money $value,
    ) {}

    public function toModel(?Declaration $declaration = null): DeclarationActivityDetail
    {
        $detail = new DeclarationActivityDetail;
        $detail->income = $this->input->declaredIncome;
        $detail->rate = $this->input->rate;
        $detail->value = $this->value;
        $detail->economicActivity()->associate($this->input->economicActivity);

        if ($declaration !== null) {
            $detail->declaration()->associate($declaration);
        }

        return $detail;
    }
}
