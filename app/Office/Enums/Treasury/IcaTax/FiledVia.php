<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * Where a declaration was filed: typed by staff at the Office (or imported),
 * or filed and signed by the taxpayer on the Counter.
 */
enum FiledVia: string
{
    case OFFICE = 'office';
    case COUNTER = 'counter';

    public function label(): string
    {
        return match ($this) {
            self::OFFICE => 'Ventanilla',
            self::COUNTER => 'Portal en línea',
        };
    }
}
