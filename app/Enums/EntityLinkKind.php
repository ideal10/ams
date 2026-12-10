<?php

namespace App\Enums;

/**
 * What an entity's product link to another system opens, so directories can
 * label it. Financiero and AMS are not stored links: their URLs are built from
 * the entity's subdomain (see Entity::financieroUrl(), officeUrl(), counterUrl()).
 */
enum EntityLinkKind: string
{
    case Website = 'website';
    case Other = 'other';
}
