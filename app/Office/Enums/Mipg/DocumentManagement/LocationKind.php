<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

/**
 * Each kind of place only goes inside the ones before it.
 */
enum LocationKind: string
{
    case Deposit = 'deposit';
    case Shelf = 'shelf';
    case Tier = 'tier';
    case Box = 'box';

    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'Depósito',
            self::Shelf => 'Estante',
            self::Tier => 'Entrepaño',
            self::Box => 'Caja',
        };
    }

    public function level(): int
    {
        return array_search($this, self::cases(), true);
    }

    public function fitsIn(self $holder): bool
    {
        return $holder->level() < $this->level();
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
