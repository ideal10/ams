<?php

namespace App\Enums;

/**
 * What an entity's product link opens, so directories can label it and SSO can
 * find the Financiero instance of an entity.
 */
enum EntityLinkKind: string
{
    case Financiero = 'financiero';
    case Website = 'website';
    case Other = 'other';
}
