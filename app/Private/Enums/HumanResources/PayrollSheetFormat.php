<?php

namespace App\Private\Enums\HumanResources;

use App\Private\Helpers\HumanResources\AportesEnLineaPayrollSheetParser;
use App\Private\Helpers\HumanResources\AsopagosPayrollSheetParser;
use App\Private\Helpers\HumanResources\SoiPayrollSheetParser;
use App\Traits\HasEnumMaps;

enum PayrollSheetFormat: string
{
    use HasEnumMaps;

    case SOI = 'SOI';
    case ASOPAGOS = 'Asopagos';
    case APORTES_EN_LINEA = 'Aportes En Linea';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::SOI->value => 'SOI',
                self::ASOPAGOS->value => 'Asopagos',
                self::APORTES_EN_LINEA->value => 'Aportes en Linea',
            ],
            'callables' => [
                self::SOI->value => SoiPayrollSheetParser::class,
                self::ASOPAGOS->value => AsopagosPayrollSheetParser::class,
                self::APORTES_EN_LINEA->value => AportesEnLineaPayrollSheetParser::class,
            ],
        ];
    }

    public function label(): string
    {
        return $this->map('labels');
    }

    public function callable(): string
    {
        return $this->map('callables');
    }

    public function parser(): string
    {
        return $this->map('callables');
    }

    public static function getValues(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
