<?php

namespace App\Enums\GestionHumana;

use App\Helpers\GestionHumana\ParseAportesEnLineaPlanilla;
use App\Helpers\GestionHumana\ParseAsopagosPlanilla;
use App\Helpers\GestionHumana\ParseSOIPlanilla;

enum OperadorPlanilla: string
{
    case SOI = 'SOI';
    case ASOPAGOS = 'Asopagos';
    case APORTES_EN_LINEA = 'Aportes En Linea';

    public function parser()
    {
        return match ($this) {
            static::SOI => ParseSOIPlanilla::class,
            static::ASOPAGOS => ParseAsopagosPlanilla::class,
            static::APORTES_EN_LINEA => ParseAportesEnLineaPlanilla::class,
            default => throw new \Exception('Operador no soportado'),
        };
    }

    public static function getNames(): array
    {
        return array_map(fn ($case) => $case->name, static::cases());
    }

    public static function getValues(): array
    {
        return array_map(fn ($case) => $case->value, static::cases());
    }
}
