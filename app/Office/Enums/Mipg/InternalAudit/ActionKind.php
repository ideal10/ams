<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum ActionKind: string
{
    case Corrective = 'corrective';
    case Preventive = 'preventive';

    public function label(): string
    {
        return match ($this) {
            self::Corrective => 'Correctiva',
            self::Preventive => 'Preventiva',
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
