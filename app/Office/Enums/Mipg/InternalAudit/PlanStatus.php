<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum PlanStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'En elaboración',
            self::Approved => 'Aprobado',
        };
    }
}
