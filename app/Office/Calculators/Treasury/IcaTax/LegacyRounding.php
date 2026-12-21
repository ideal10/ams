<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * The roundings Financiero's ICA screen (`teso-industria.php`) uses.
 */
final class LegacyRounding
{
    /**
     * `R(x) = round(ceil(x) / 1000) * 1000`: up to a whole peso, then to the
     * nearest thousand, half up.
     */
    public static function toNearestThousand(Money $money): Money
    {
        $wholePesos = (float) MoneyFactory::toDecimalString(MoneyFactory::ceilToMajorUnit($money));

        return self::fromFloat(round($wholePesos / 1000, 0, PHP_ROUND_HALF_UP) * 1000);
    }

    /**
     * Line 38: `round(35 - 36 + 37, -3)`, half up, with no ceil first.
     */
    public static function toNearestThousandHalfUp(Money $money): Money
    {
        return self::fromFloat(round((float) MoneyFactory::toDecimalString($money), -3, PHP_ROUND_HALF_UP));
    }

    public static function toWholePeso(Money $money): Money
    {
        return MoneyFactory::ceilToMajorUnit($money);
    }

    /**
     * `$amount * $numerator / $denominator`, to the cent, half up.
     */
    public static function ratio(Money $amount, string $numerator, int|string $denominator): Money
    {
        return $amount->multiply($numerator, Money::ROUND_HALF_UP)->divide((string) $denominator, Money::ROUND_HALF_UP);
    }

    private static function fromFloat(float $value): Money
    {
        return MoneyFactory::fromDecimalString(number_format($value, 2, '.', ''));
    }
}
