<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

/**
 * What happens to a series once its retention ends (Acuerdo AGN 001 de 2024,
 * arts. 4.5.2 to 4.5.4), with the codes the TRD prints.
 */
enum FinalDisposition: string
{
    case Conservation = 'CT';
    case Selection = 'S';
    case Elimination = 'E';

    public function label(): string
    {
        return match ($this) {
            self::Conservation => 'Conservación total',
            self::Selection => 'Selección',
            self::Elimination => 'Eliminación',
        };
    }

    /**
     * @return array<string, string> code => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
