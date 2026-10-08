<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\TenantFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class TenantBindingTest extends TenantTestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/private/api/financiero/property-tax/properties';

    private function principalForAnotherTenant(): FinancieroServicePrincipal
    {
        $otherTenant = Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid()]));

        return FinancieroServicePrincipalFactory::new()->create(['tenant_id' => $otherTenant->id]);
    }

    public function test_principal_of_the_same_tenant_is_accepted(): void
    {
        $principal = FinancieroServicePrincipalFactory::new()->create(['tenant_id' => $this->tenant->id]);

        $token = $principal->createToken('financiero', ['property-tax:read'])->plainTextToken;

        $this->withToken($token)->getJson(self::ENDPOINT)->assertOk();
    }

    public function test_real_token_minted_for_another_tenant_is_rejected(): void
    {
        $token = $this->principalForAnotherTenant()->createToken('financiero', ['property-tax:read'])->plainTextToken;

        $this->withToken($token)->getJson(self::ENDPOINT)->assertForbidden();
    }

    public function test_acting_principal_of_another_tenant_is_rejected(): void
    {
        Sanctum::actingAs($this->principalForAnotherTenant(), ['property-tax:read'], 'financiero_service');

        $this->getJson(self::ENDPOINT)->assertForbidden();
    }

    public function test_other_tenant_principal_cannot_mint_embed_tokens(): void
    {
        Sanctum::actingAs($this->principalForAnotherTenant(), ['embed-login:write'], 'financiero_service');

        $this->postJson('/private/api/financiero/embed-tokens', ['username' => 'x', 'name' => 'X'])
            ->assertForbidden();
    }
}
