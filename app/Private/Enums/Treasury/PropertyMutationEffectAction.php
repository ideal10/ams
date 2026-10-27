<?php

namespace App\Private\Enums\Treasury;

/**
 * A row an applied property mutation line touched, in the order annulling must
 * reverse it.
 */
enum PropertyMutationEffectAction: string
{
    case PROPERTY_CREATED = 'property_created';
    case PROPERTY_RESTORED = 'property_restored';
    case CANCELLED = 'cancelled';
    case INSCRIBED = 'inscribed';
    case ASSESSMENT_REPOINTED = 'assessment_repointed';

    public function label(): string
    {
        return match ($this) {
            self::PROPERTY_CREATED => 'Predio creado',
            self::PROPERTY_RESTORED => 'Predio restaurado',
            self::CANCELLED => 'Cancelado',
            self::INSCRIBED => 'Inscrito',
            self::ASSESSMENT_REPOINTED => 'Liquidación trasladada',
        };
    }
}
