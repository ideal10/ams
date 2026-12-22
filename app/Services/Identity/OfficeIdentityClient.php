<?php

namespace App\Services\Identity;

use App\Models\Entity;
use App\Models\OAuthClient;
use App\Models\Tenant;

/**
 * Whether an entity's Office signs in through IDEAL.10 (the issuer) instead
 * of its own username and password: the issuer is enabled and the entity has
 * a usable `office` client (`php artisan identity:client {entity} --product=office`).
 * There is no other switch and no fallback form.
 */
class OfficeIdentityClient
{
    /**
     * The entity's Office client, or null while Office keeps its own sign-in.
     */
    public static function for(?Entity $entity): ?OAuthClient
    {
        if ($entity === null || ! IssuerSettings::enabled()) {
            return null;
        }

        $client = OAuthClient::query()
            ->with('entity')
            ->where('entity_id', $entity->getKey())
            ->where('product', OAuthClient::PRODUCT_OFFICE)
            ->first();

        return $client?->isUsable() ? $client : null;
    }

    /**
     * The Office client of the tenant being served, if any.
     */
    public static function current(): ?OAuthClient
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? self::for($tenant->entityRecord) : null;
    }
}
