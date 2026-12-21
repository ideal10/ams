<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * How line 37 (late interest) is worked out. `DAILY` accrues from the due
 * date with the monthly late rate (`InterestRate`), as property tax does;
 * `PERCENTAGE` applies a typed percentage, as Financiero's screen did;
 * `FROZEN` keeps the imported amount and accrues nothing more.
 */
enum InterestMode: string
{
    case DAILY = 'daily';
    case PERCENTAGE = 'percentage';
    case FROZEN = 'frozen';

    public function label(): string
    {
        return match ($this) {
            self::DAILY => 'Diario desde el vencimiento',
            self::PERCENTAGE => 'Porcentaje digitado',
            self::FROZEN => 'Congelado (importado)',
        };
    }
}
