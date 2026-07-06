<?php

namespace App\Private\Enums\Treasury;

enum PropertyDataImportType: string
{
    case IGAC_R1 = 'igac_r1';
    case IGAC_R2 = 'igac_r2';
    case IGAC_RES = 'igac_res';

    public function label(): string
    {
        return match ($this) {
            self::IGAC_R1 => 'IGAC Anual R1',
            self::IGAC_R2 => 'IGAC Anual R2 (Estratos)',
            self::IGAC_RES => 'IGAC Resolución',
        };
    }

    /**
     * Accepted fixed line widths for this file type.
     *
     * @return array<int>
     */
    public function lineWidths(): array
    {
        return match ($this) {
            self::IGAC_R1, self::IGAC_R2 => [312, 297],
            self::IGAC_RES => [410],
        };
    }
}
