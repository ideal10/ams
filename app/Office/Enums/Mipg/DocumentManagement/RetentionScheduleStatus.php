<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

enum RetentionScheduleStatus: string
{
    case Draft = 'draft';
    case Current = 'current';
    case Historical = 'historical';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Current => 'Vigente',
            self::Historical => 'Histórica',
        };
    }
}
