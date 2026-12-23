<?php

namespace App\Office\Enums\Mipg\Processes;

/**
 * The classes of Financiero (`dominios` PROCESOS_CALIDAD), with its codes.
 */
enum ProcessClassification: string
{
    case Strategic = '1';
    case Core = '2';
    case Support = '3';
    case Evaluation = '4';
    case MapInput = '5';
    case MapOutput = '6';

    public function label(): string
    {
        return match ($this) {
            self::Strategic => 'Estratégico',
            self::Core => 'Misional',
            self::Support => 'De apoyo',
            self::Evaluation => 'De evaluación',
            self::MapInput => 'Entrada del mapa',
            self::MapOutput => 'Salida del mapa',
        };
    }

    /** The inputs and outputs only draw the process map: nobody works in them. */
    public function isAuditable(): bool
    {
        return ! in_array($this, [self::MapInput, self::MapOutput], true);
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
