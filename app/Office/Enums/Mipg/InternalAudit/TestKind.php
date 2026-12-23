<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * A control well designed is tested in its operation; without one, the facts
 * themselves are examined.
 */
enum TestKind: string
{
    case Operation = 'operation';
    case Substantive = 'substantive';

    public function label(): string
    {
        return match ($this) {
            self::Operation => 'Eficacia operativa',
            self::Substantive => 'Sustantiva',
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
