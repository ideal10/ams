<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum TestResult: string
{
    case Pending = 'pending';
    case Satisfactory = 'satisfactory';
    case Exception = 'exception';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Satisfactory => 'Cumple',
            self::Exception => 'No cumple',
            self::NotApplicable => 'No aplica',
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
