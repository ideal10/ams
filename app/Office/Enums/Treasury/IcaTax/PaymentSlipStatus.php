<?php

namespace App\Office\Enums\Treasury\IcaTax;

enum PaymentSlipStatus: string
{
    case OPEN = 'open';
    case PAID = 'paid';
    case EXPIRED = 'expired';
    case VOIDED = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Vigente',
            self::PAID => 'Pagado',
            self::EXPIRED => 'Vencido',
            self::VOIDED => 'Anulado',
        };
    }
}
