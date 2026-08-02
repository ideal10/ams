<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * Personal access token for FinancieroServicePrincipal.
 *
 * FinancieroServicePrincipal lives on the central connection, but every real
 * request to a Financiero bridge route already has its default connection
 * switched to the tenant database by the `tenancy` middleware before auth
 * resolves. Sanctum's shared PersonalAccessToken model has no connection
 * override, so a bare lookup during that request would silently miss tokens
 * created on the central connection. Forcing the connection on the shared
 * model would fix this but break every tenant-scoped token flow that
 * correctly relies on the ambient tenant connection (e.g. PrivateUser
 * embed-login tokens) — so this dedicated subclass exists to isolate the fix
 * to FinancieroServicePrincipal alone. See FinancieroServiceGuard.
 */
class FinancieroServiceToken extends PersonalAccessToken
{
    protected $connection = 'mysql';

    protected $table = 'personal_access_tokens';
}
