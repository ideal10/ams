<?php

namespace App;

use Illuminate\Support\Str;

/**
 * Financiero's modules, by their id (`modulos.id_modulo`). Copied from
 * Financiero's menu definition (Librerias/services/Navegacion/Utiles/
 * Variables.php, the active MODULO_* constants): a module added there must
 * be added here too before help can be filed under it.
 */
class FinancieroModules
{
    private const MODULES = [
        0 => 'Administración',
        1 => 'Contabilidad',
        2 => 'Gestión humana',
        4 => 'Tesorería',
        5 => 'Almacén',
        6 => 'Activos fijos',
        7 => 'Herramientas MIPG',
        8 => 'Contratación',
        9 => 'Planeación',
        10 => 'Servicios públicos',
        11 => 'Presupuesto CCPET',
        12 => 'Informes',
        13 => 'Parametrización',
        14 => 'Área de movilidad',
    ];

    /** @return array<int, string> id => name, in alphabetical order */
    public static function all(): array
    {
        $modules = self::MODULES;
        uasort($modules, fn (string $a, string $b): int => strcmp(Str::ascii($a), Str::ascii($b)));

        return $modules;
    }

    /** @return list<int> */
    public static function ids(): array
    {
        return array_keys(self::MODULES);
    }

    /** The module's name, or null for no module or one no longer listed. */
    public static function name(?int $id): ?string
    {
        return $id === null ? null : (self::MODULES[$id] ?? null);
    }

    /** @return list<array{id: int, name: string}> for a select */
    public static function options(): array
    {
        return collect(static::all())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all();
    }
}
