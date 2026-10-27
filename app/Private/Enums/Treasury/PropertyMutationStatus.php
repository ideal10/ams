<?php

namespace App\Private\Enums\Treasury;

/**
 * Lifecycle of a property mutation: lines are edited while it is a draft, apply
 * makes it applied, and annulling reverses its effects.
 */
enum PropertyMutationStatus: string
{
    case DRAFT = 'draft';
    case APPLIED = 'applied';
    case ANNULLED = 'annulled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Borrador',
            self::APPLIED => 'Aplicada',
            self::ANNULLED => 'Anulada',
        };
    }
}
