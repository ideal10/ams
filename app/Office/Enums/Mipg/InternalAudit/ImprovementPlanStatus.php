<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum ImprovementPlanStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'En formulación',
            self::Submitted => 'Por aprobar',
            self::Approved => 'En ejecución',
            self::Closed => 'Cerrado',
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
