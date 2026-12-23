<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

/**
 * An eliminated file keeps its record and loses its documents.
 */
enum ArchiveFileStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Eliminated = 'eliminated';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierto',
            self::Closed => 'Cerrado',
            self::Eliminated => 'Eliminado',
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
