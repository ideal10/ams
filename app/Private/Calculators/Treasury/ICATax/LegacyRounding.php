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

    /**
     * `total_payable` (id38) is the one figure teso-industria.php rounds
     * differently from every other derived amount: a plain half-up round to
     * the nearest thousand with no ceil-to-whole-unit step first —
     * `round($_POST['id35'] - $_POST['id36'] + $_POST['id37'], -3, PHP_ROUND_HALF_UP)`
     * (teso-industria.php:1102). Using toNearestThousand() here instead
     * over-rounds whenever the pre-rounding value has a fractional-peso
     * remainder just below a thousand boundary (e.g. 1499.99 rounds to 1000
     * with this method, but to 2000 via ceil-first toNearestThousand()).
     */
    public static function toNearestThousandHalfUp(Money $money): Money
    {
        $value = (float) MoneyFactory::toDecimalString($money);

        $rounded = round($value, -3, PHP_ROUND_HALF_UP);

        return MoneyFactory::fromDecimalString((string) $rounded);
    }
}
