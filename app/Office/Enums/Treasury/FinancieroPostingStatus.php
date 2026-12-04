<?php

namespace App\Office\Enums\Treasury;

/**
 * Where a booking in Financiero's Contabilidad stands.
 *
 * `PENDING` → `PROCESSING` → `POSTED` or `FAILED` for the bookings AMS sends;
 * `FAILED` goes back to `PENDING` on a retry. `EXTERNAL` was booked in
 * Financiero first (a cash-desk receipt), so AMS sends nothing.
 * `MANUAL_REQUIRED` must be booked by staff in Financiero, which makes it
 * `RESOLVED`. `SKIPPED` had nothing left to book when its turn came (the
 * payment was reversed before its voucher went out).
 */
enum FinancieroPostingStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case POSTED = 'posted';
    case FAILED = 'failed';
    case EXTERNAL = 'external';
    case MANUAL_REQUIRED = 'manual_required';
    case RESOLVED = 'resolved';
    case SKIPPED = 'skipped';

    /**
     * Whether the booking still needs someone or something to act on it.
     */
    public function needsAttention(): bool
    {
        return in_array($this, [self::FAILED, self::MANUAL_REQUIRED], true);
    }

    public function isDone(): bool
    {
        return in_array($this, [self::POSTED, self::EXTERNAL, self::RESOLVED, self::SKIPPED], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pendiente',
            self::PROCESSING => 'Enviando',
            self::POSTED => 'Contabilizado',
            self::FAILED => 'Fallido',
            self::EXTERNAL => 'Registrado en Financiero',
            self::MANUAL_REQUIRED => 'Requiere registro manual',
            self::RESOLVED => 'Registrado manualmente',
            self::SKIPPED => 'Omitido',
        };
    }

    /**
     * The `StatusBadge` variant the screens show it with.
     */
    public function variant(): string
    {
        return match ($this) {
            self::POSTED, self::EXTERNAL, self::RESOLVED => 'success',
            self::FAILED => 'danger',
            self::MANUAL_REQUIRED => 'warning',
            self::PENDING, self::PROCESSING => 'info',
            self::SKIPPED => 'secondary',
        };
    }
}
