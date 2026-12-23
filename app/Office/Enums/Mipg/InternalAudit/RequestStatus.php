<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum RequestStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Returned = 'returned';
    case Accepted = 'accepted';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Pendiente',
            self::Answered => 'Entregada',
            self::Returned => 'Devuelta',
            self::Accepted => 'Recibida',
        };
    }

    /** Whether it waits for who is audited. */
    public function isPending(): bool
    {
        return $this === self::Open || $this === self::Returned;
    }
}
