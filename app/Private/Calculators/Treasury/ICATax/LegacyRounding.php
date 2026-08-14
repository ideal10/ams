<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Support\Money\MoneyFactory;
use Money\Money;

/**
 * teso-industria.php rounds every derived money figure the same way:
 * `round(ceil($value) / 1000, 0) * 1000` — round up to a whole currency
 * unit, then round to the nearest thousand (COP has no meaningful
 * sub-thousand precision for these amounts).
 */
class LegacyRounding
{
    public static function toNearestThousand(Money $money): Money
    {
        $wholeUnit = (float) MoneyFactory::toDecimalString(MoneyFactory::ceilToMajorUnit($money));

        $rounded = round($wholeUnit / 1000) * 1000;

        return MoneyFactory::fromDecimalString((string) $rounded);
    }
}
