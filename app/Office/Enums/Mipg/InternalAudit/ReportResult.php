<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * What the report concludes of the risk management and the control of the unit.
 */
enum ReportResult: string
{
    case Effective = 'effective';
    case Partial = 'partial';
    case Ineffective = 'ineffective';

    public function label(): string
    {
        return match ($this) {
            self::Effective => 'Eficaz',
            self::Partial => 'Eficaz con deficiencias',
            self::Ineffective => 'No eficaz',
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
