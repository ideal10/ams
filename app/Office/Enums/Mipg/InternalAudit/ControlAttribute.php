<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * What the design of a control is rated by, up to 100 (Guía de auditoría
 * interna basada en riesgos, v5, tabla 23).
 */
enum ControlAttribute: string
{
    case Responsible = 'responsible';
    case Periodicity = 'periodicity';
    case Documentation = 'documentation';
    case Kind = 'kind';
    case Automation = 'automation';

    public function label(): string
    {
        return match ($this) {
            self::Responsible => 'Responsable',
            self::Periodicity => 'Periodicidad',
            self::Documentation => 'Documentación',
            self::Kind => 'Tipo de control',
            self::Automation => 'Implementación',
        };
    }

    /**
     * @return array<string, array{0: string, 1: int}> option => label and points
     */
    public function options(): array
    {
        return match ($this) {
            self::Responsible => ['suitable' => ['Asignado y con autoridad', 25], 'assigned' => ['Asignado sin autoridad suficiente', 15], 'none' => ['Sin asignar o sin segregación', 10]],
            self::Periodicity => ['defined' => ['Definida y oportuna', 10], 'undefined' => ['Sin definir', 0]],
            self::Documentation => ['documented' => ['Documentado', 15], 'undocumented' => ['Sin documentar', 0]],
            self::Kind => ['preventive' => ['Preventivo', 25], 'detective' => ['Detectivo', 15], 'corrective' => ['Correctivo', 10]],
            self::Automation => ['automatic' => ['Automático', 25], 'manual' => ['Manual', 15]],
        };
    }

    /**
     * @param  array<string, string>  $design  attribute => option
     */
    public static function rate(array $design): int
    {
        return array_sum(array_map(fn (self $attribute): int => $attribute->options()[$design[$attribute->value] ?? ''][1] ?? 0, self::cases()));
    }

    /**
     * @return list<array{key: string, label: string, options: list<array{key: string, label: string, points: int}>}>
     */
    public static function form(): array
    {
        return array_map(fn (self $attribute): array => [
            'key' => $attribute->value, 'label' => $attribute->label(),
            'options' => array_map(fn (string $key, array $option): array => ['key' => $key, 'label' => $option[0], 'points' => $option[1]], array_keys($attribute->options()), $attribute->options()),
        ], self::cases());
    }
}
