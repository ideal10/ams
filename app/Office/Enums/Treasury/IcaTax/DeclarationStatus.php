<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * Where a declaration stands. Only a draft may change; a filed declaration
 * is corrected by a new version, which supersedes it once filed.
 */
enum DeclarationStatus: string
{
    case DRAFT = 'draft';
    case AWAITING_SIGNATURE = 'awaiting_signature';
    case FILED = 'filed';
    case SUPERSEDED = 'superseded';
    case VOIDED = 'voided';

    public function isEditable(): bool
    {
        return $this === self::DRAFT;
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Borrador',
            self::AWAITING_SIGNATURE => 'Pendiente de firma',
            self::FILED => 'Presentada',
            self::SUPERSEDED => 'Corregida',
            self::VOIDED => 'Anulada',
        };
    }
}
