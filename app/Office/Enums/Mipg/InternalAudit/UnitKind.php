<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum UnitKind: string
{
    case Process = 'process';
    case Dependency = 'dependency';
    case Project = 'project';
    case System = 'system';
    case Plan = 'plan';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Process => 'Proceso',
            self::Dependency => 'Dependencia',
            self::Project => 'Proyecto',
            self::System => 'Sistema de información',
            self::Plan => 'Plan o programa',
            self::Other => 'Otro',
        };
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
