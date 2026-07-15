<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Personal access tokens are stored only in the central schema (shared across
 * Admin/Private/Public/financiero-service tokenables), so token lookups must
 * always hit the central connection even while a tenant connection is active.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use CentralConnection;
}
