<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * The kind of activity a declaration is filed for (legacy `tipo_impuesto`):
 * it picks Financiero's ICA income code, and changes no calculation.
 */
enum ActivityType: string
{
    case COMMERCIAL = 'commercial';
    case INDUSTRIAL = 'industrial';
    case SERVICES = 'services';

    /** Financiero's income code (`tesoingresos_ica.codigo`). */
    public function financieroIncomeCode(): string
    {
        return match ($this) {
            self::COMMERCIAL => '01',
            self::INDUSTRIAL => '02',
            self::SERVICES => '03',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::COMMERCIAL => 'Comercial',
            self::INDUSTRIAL => 'Industrial',
            self::SERVICES => 'Servicios',
        };
    }
}
