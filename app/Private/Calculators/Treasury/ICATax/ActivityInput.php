<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Models\Treasury\ICATax\EconomicActivity;
use Money\Money;

/**
 * A single declared CIIU activity row from the "Actividades Gravadas" tab.
 * The rate is snapshotted from EconomicActivity at declaration time so a
 * later catalog change never rewrites an already-filed declaration.
 */
readonly class ActivityInput
{
    public function __construct(
        public EconomicActivity $economicActivity,
        public Money $declaredIncome,
        public float $rate,
    ) {}
}
