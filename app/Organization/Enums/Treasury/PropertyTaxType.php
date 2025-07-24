<?php

namespace App\Organization\Enums\Treasury;

enum PropertyTaxType: string
{
    case Property = 'property';
    case Firebrigade = 'firebrigade';
    case Environmental = 'environmental';
    case StreetLighting = 'street_lighting';
}
