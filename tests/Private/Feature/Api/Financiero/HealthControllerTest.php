<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\Tenant;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\TenantFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class HealthControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/private/api/financiero/health';

    public function test_requires_a_service_token(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
    }

    public function test_reports_ok_for_the_tenant_principal(): void
    {
        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $this->tenant->id])
            ->createToken('financiero', [])->plainTextToken;

        $this->withToken($token)->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('tenant', $this->tenant->id)
            ->assertJsonStructure(['time']);
    }

    public function test_rejects_a_principal_of_another_tenant(): void
    {
        $other = Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid()]));
        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $other->id])
            ->createToken('financiero', [])->plainTextToken;

        $this->withToken($token)->getJson(self::ENDPOINT)->assertForbidden();
    }
}
