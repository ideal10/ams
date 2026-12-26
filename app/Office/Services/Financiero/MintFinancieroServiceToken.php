<?php

namespace App\Office\Services\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gives the tenant's financiero service principal a new Sanctum token and
 * returns its plaintext (only retrievable at creation). The earlier tokens
 * keep working for a day, so that nothing is refused until Financiero has the
 * new one.
 */
class MintFinancieroServiceToken
{
    /**
     * @var list<string>
     */
    public const ABILITIES = [
        'property-tax:read',
        'property-tax:write',
        'payroll:read',
        'payroll:write',
        'embed-login:write',
        'content:read',
    ];

    /** Hours the replaced tokens keep working. */
    public const int OVERLAP_HOURS = 24;

    public function __invoke(Tenant $tenant): string
    {
        $principal = FinancieroServicePrincipal::firstOrCreate(['tenant_id' => $tenant->id], ['name' => 'financiero-dev']);
        $expiresAt = now()->addHours(self::OVERLAP_HOURS);

        $principal->tokens()->where('expires_at', '<=', now())->delete();
        $principal->tokens()
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $expiresAt))
            ->update(['expires_at' => $expiresAt]);

        return $principal->createToken('financiero-dev', self::ABILITIES)->plainTextToken;
    }
}
