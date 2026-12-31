<?php

namespace App\Office\Enums\Treasury;

enum TransactionStatus: string
{
    case CREATED = 'created';
    case PROCESSING = 'processing';

    case SUCCEEDED = 'succeeded';

    case DECLINED = 'declined';   // business rejection
    case ERROR = 'error';         // technical failure

    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';

    case AWAITING_PAYMENT = 'awaiting_payment'; // offline/cash channels

    public function label(): string
    {
        return __('office.treasury.transaction_status.'.$this->value);
    }

    /**
     * Terminal statuses represent a closed transaction — no retries should be allowed.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::SUCCEEDED, self::DECLINED, self::CANCELLED, self::EXPIRED, self::ERROR => true,
            default => false,
        };
    }

    /**
     * Returns true if the payment is still open and should not allow a new transaction to start.
     */
    public function isOpen(): bool
    {
        return match ($this) {
            self::CREATED, self::PROCESSING, self::AWAITING_PAYMENT => true,
            default => false,
        };
    }
}
