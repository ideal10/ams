<?php

namespace App\Office\Enums\Treasury\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\LegacyRounding;
use Money\Money;

/**
 * How a concept's amount is rounded. `NEAREST_THOUSAND` is Financiero's
 * `round(ceil(x) / 1000) * 1000`.
 */
enum ConceptRounding: string
{
    case NONE = 'none';
    case WHOLE_PESO = 'whole_peso';
    case NEAREST_THOUSAND = 'nearest_thousand';

    public function apply(Money $amount): Money
    {
        return match ($this) {
            self::NONE => $amount,
            self::WHOLE_PESO => LegacyRounding::toWholePeso($amount),
            self::NEAREST_THOUSAND => LegacyRounding::toNearestThousand($amount),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Sin redondeo',
            self::WHOLE_PESO => 'Al peso',
            self::NEAREST_THOUSAND => 'Al mil más cercano',
        };
    }
}
