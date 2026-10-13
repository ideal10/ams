<?php

namespace App\Listeners;

use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;

/**
 * spatie/laravel-permission caches the whole permission table under one key
 * and in memory. With one database per tenant that would leak one tenant's
 * roles into another, so the key follows the active tenant and the in-memory
 * copy is dropped whenever tenancy starts or ends.
 */
class ScopePermissionCacheToTenant
{
    private const BASE_KEY = 'spatie.permission.cache';

    public function handle(TenancyBootstrapped|RevertedToCentralContext $event): void
    {
        $suffix = $event instanceof TenancyBootstrapped ? '.'.$event->tenancy->tenant->getTenantKey() : '';

        config(['permission.cache.key' => self::BASE_KEY.$suffix]);

        $registrar = app(PermissionRegistrar::class);
        $registrar->initializeCache();
        $registrar->clearPermissionsCollection();
    }
}
