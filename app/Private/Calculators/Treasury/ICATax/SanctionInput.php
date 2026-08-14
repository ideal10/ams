<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\DeclarationSanction;
use App\Private\Models\Treasury\ICATax\Sanction;
use Money\Money;

/**
 * A single declared sanction line. `value` is already resolved by the
 * caller (staff selects a sanction and enters/confirms its value), matching
 * legacy's `ddesvalores[]` line items — nothing derives value from
 * Sanction->rate here, the lines are simply summed by the orchestrator.
 */
readonly class SanctionInput
{
    public function __construct(
        public Sanction $sanction,
        public Money $value,
    ) {}

    public function toModel(?Declaration $declaration = null): DeclarationSanction
    {
        $model = new DeclarationSanction;
        $model->value = $this->value;
        $model->sanction()->associate($this->sanction);

        if ($declaration !== null) {
            $model->declaration()->associate($declaration);
        }

        return $model;
    }
}
