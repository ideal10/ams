<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Financiero Service Principal
 *
 * Represents financiero (the legacy property-tax/treasury application) acting
 * as itself, server-to-server, for a given tenant — not a logged-in user.
 * Authenticates via Sanctum personal access tokens scoped with abilities
 * (e.g. `property-tax:read`, `property-tax:write`, `payroll:read`,
 * `embed-login:write`, `content:read`).
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 */
class FinancieroServicePrincipal extends Authenticatable
{
    use HasApiTokens, HasFactory;

    /**
     * This table lives in the central schema (FK to `tenants`), but every
     * request that authenticates against it has tenancy already initialized,
     * which swaps Eloquent's default connection to the tenant database.
     * Force the central connection explicitly so lookups don't silently
     * miss against the wrong database.
     */
    protected $connection = 'mysql';

    protected $table = 'financiero_service_principals';

    protected $fillable = [
        'tenant_id',
        'name',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Explicitly use FinancieroServiceToken (forced central connection)
     * instead of Sanctum's shared, tenant-connection-following default.
     */
    public function tokens(): MorphMany
    {
        return $this->morphMany(FinancieroServiceToken::class, 'tokenable');
    }
}
