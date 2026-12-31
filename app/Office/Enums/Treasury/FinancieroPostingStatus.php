<?php

namespace App\Office\Enums\Treasury;

/**
 * Where a message to Financiero, or a booking in its Contabilidad, stands.
 *
 * `PENDING` → `PROCESSING` → `POSTED` for what AMS sends. A temporary problem
 * takes it back to `PENDING` until its next try, and so does an entity whose
 * Financiero is not set up. `FAILED` means only that staff must act on its
 * data. `WAITING` cannot be taken by the entity's Financiero until it is
 * updated, and leaves by itself then. `EXTERNAL` was booked in Financiero
 * first (a cash-desk receipt), so AMS sends nothing. `MANUAL_REQUIRED` must be
 * booked by staff in Financiero; that, or booking by hand what failed or
 * waits, makes it `RESOLVED`. `SKIPPED` had nothing left to book when its turn
 * came (the payment was reversed before its voucher went out).
 */
enum FinancieroPostingStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case WAITING = 'waiting';
    case POSTED = 'posted';
    case FAILED = 'failed';
    case EXTERNAL = 'external';
    case MANUAL_REQUIRED = 'manual_required';
    case RESOLVED = 'resolved';
    case SKIPPED = 'skipped';

    public function isDone(): bool
    {
        return in_array($this, [self::POSTED, self::EXTERNAL, self::RESOLVED, self::SKIPPED], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pendiente',
            self::PROCESSING => 'Enviando',
            self::WAITING => 'Espera actualización de Financiero',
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
            self::PENDING, self::PROCESSING, self::WAITING => 'info',
            self::SKIPPED => 'secondary',
        };
    }
}
