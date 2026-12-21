<?php

namespace App\Office\Enums\Treasury\IcaTax;

enum TaxpayerStatus: string
{
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Activo',
            self::SUSPENDED => 'Suspendido',
            self::CANCELLED => 'Cancelado',
        };
    }
}
