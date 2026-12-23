<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum FindingStatus: string
{
    case Draft = 'draft';
    case Communicated = 'communicated';
    case Confirmed = 'confirmed';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Communicated => 'Comunicado',
            self::Confirmed => 'Confirmado',
            self::Withdrawn => 'Retirado',
        };
    }
}
