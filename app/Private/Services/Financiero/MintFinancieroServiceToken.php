<?php

namespace App\Private\Services\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;

/**
 * Replaces the tenant's financiero service principal with a freshly minted
 * one and returns its plaintext Sanctum token (only retrievable at creation).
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
    ];

    public function __invoke(Tenant $tenant): string
    {
        FinancieroServicePrincipal::where('tenant_id', $tenant->id)->get()->each->delete();

        $principal = FinancieroServicePrincipal::create([
            'tenant_id' => $tenant->id,
            'name' => 'financiero-dev',
        ]);

        return $principal->createToken('financiero-dev', self::ABILITIES)->plainTextToken;
    }
}
