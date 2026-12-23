<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

enum ArchiveTransferStatus: string
{
    case Sent = 'sent';
    case Received = 'received';
    case Annulled = 'annulled';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Por recibir',
            self::Received => 'Recibida',
            self::Annulled => 'Anulada',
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
