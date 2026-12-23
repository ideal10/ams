<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum Sampling: string
{
    case All = 'all';
    case Statistical = 'statistical';
    case Judgement = 'judgement';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Toda la población',
            self::Statistical => 'Muestra estadística',
            self::Judgement => 'Muestra a criterio del auditor',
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
