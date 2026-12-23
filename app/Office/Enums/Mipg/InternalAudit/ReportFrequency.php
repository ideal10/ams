<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * How often the law asks for a report. The calendar of a year has the ones
 * due in it, so the first period is of the year before.
 */
enum ReportFrequency: string
{
    case Annual = 'annual';
    case Semiannual = 'semiannual';
    case Quarterly = 'quarterly';
    case Occasional = 'occasional';

    public function label(): string
    {
        return match ($this) {
            self::Annual => 'Anual',
            self::Semiannual => 'Cada seis meses',
            self::Quarterly => 'Trimestral',
            self::Occasional => 'Según el caso',
        };
    }

    /**
     * @return list<string> what each report due in the year is about; none for the occasional ones, added by hand
     */
    public function periods(int $year): array
    {
        $before = $year - 1;

        return match ($this) {
            self::Annual => ["Vigencia {$before}"],
            self::Semiannual => ["Julio a diciembre de {$before}", "Enero a junio de {$year}"],
            self::Quarterly => ["Octubre a diciembre de {$before}", "Enero a marzo de {$year}", "Abril a junio de {$year}", "Julio a septiembre de {$year}"],
            self::Occasional => [],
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
