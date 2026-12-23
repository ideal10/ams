<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

/**
 * The archive a file is in. Places exist in the first two: the historical
 * one uses those of the central archive.
 */
enum ArchiveStage: string
{
    case Management = 'management';
    case Central = 'central';
    case Historical = 'historical';

    public function label(): string
    {
        return match ($this) {
            self::Management => 'Archivo de gestión',
            self::Central => 'Archivo central',
            self::Historical => 'Archivo histórico',
        };
    }

    /** The archive whose places its files use. */
    public function places(): self
    {
        return $this === self::Management ? self::Management : self::Central;
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }

    /**
     * The archives that have places.
     *
     * @return array<string, string> value => label
     */
    public static function withLocations(): array
    {
        return [self::Management->value => self::Management->label(), self::Central->value => self::Central->label()];
    }
}
