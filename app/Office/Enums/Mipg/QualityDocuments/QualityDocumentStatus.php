<?php

namespace App\Office\Enums\Mipg\QualityDocuments;

enum QualityDocumentStatus: string
{
    case Current = 'current';
    /** Still applies while its next version is prepared. */
    case InImprovement = 'in_improvement';
    case Repealed = 'repealed';

    public function label(): string
    {
        return match ($this) {
            self::Current => 'Vigente',
            self::InImprovement => 'En mejora',
            self::Repealed => 'Derogado',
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
