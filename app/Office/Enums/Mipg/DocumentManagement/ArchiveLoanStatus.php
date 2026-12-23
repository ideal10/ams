<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

enum ArchiveLoanStatus: string
{
    case Requested = 'requested';
    case Delivered = 'delivered';
    /** Never stored: a delivered one whose day passed. */
    case Overdue = 'overdue';
    case Returned = 'returned';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Solicitado',
            self::Delivered => 'Prestado',
            self::Overdue => 'Vencido',
            self::Returned => 'Devuelto',
            self::Rejected => 'Rechazado',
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
