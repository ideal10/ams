<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

/**
 * How public the information of a file is (Ley 1712 de 2014). Inside the
 * entity only the reserved ones are restricted; see `ArchiveAccess`.
 */
enum AccessLevel: string
{
    case Public = 'public';
    case Classified = 'classified';
    case Reserved = 'reserved';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Pública',
            self::Classified => 'Clasificada',
            self::Reserved => 'Reservada',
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
