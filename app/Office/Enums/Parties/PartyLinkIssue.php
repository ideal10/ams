<?php

namespace App\Office\Enums\Parties;

/**
 * Why `parties:backfill-property-owners` left a property owner without a
 * party, for staff to review.
 */
enum PartyLinkIssue: string
{
    /** A blank, unknown or made-up identification number (zeros, one repeated digit, too short). */
    case PlaceholderIdentification = 'placeholder_identification';

    /** The same number appears with different identification types. */
    case IdentificationTypeConflict = 'identification_type_conflict';

    /** The owner's name is too far from the party's (or from the number's other owners). */
    case NameMismatch = 'name_mismatch';

    public function label(): string
    {
        return match ($this) {
            self::PlaceholderIdentification => 'Identificación vacía o de relleno',
            self::IdentificationTypeConflict => 'El número aparece con distintos tipos de identificación',
            self::NameMismatch => 'El nombre no coincide con el del tercero',
        };
    }
}
