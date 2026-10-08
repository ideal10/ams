<?php

namespace Tests\Private\Feature;

use App\Models\FinancieroServicePrincipal;
use Illuminate\Support\Facades\Artisan;
use Tests\TenantTestCase;

class EnsureFinancieroServiceTokenTest extends TenantTestCase
{
    public function test_minted_token_carries_every_ability_the_bridge_routes_check(): void
    {
        $this->artisan('financiero:ensure-service-token', [
            'tenant' => $this->tenant->id,
            '--scheme' => 'https',
            '--host' => 'ams.test',
            '--port' => '443',
        ])->assertExitCode(0);

        $abilities = FinancieroServicePrincipal::where('tenant_id', $this->tenant->id)->firstOrFail()->tokens()->firstOrFail()->abilities;

        $this->assertEqualsCanonicalizing(
            ['property-tax:read', 'property-tax:write', 'payroll:read', 'payroll:write', 'embed-login:write'],
            $abilities,
        );
    }

    public function test_minted_token_can_update_the_payroll_operator_setting(): void
    {
        Artisan::call('financiero:ensure-service-token', [
            'tenant' => $this->tenant->id,
            '--scheme' => 'https',
            '--host' => 'ams.test',
            '--port' => '443',
        ]);

        preg_match('/--token="([^"]+)"/', Artisan::output(), $matches);

        $this->withToken($matches[1])
            ->putJson('/private/api/financiero/payroll/operator-setting', ['payroll_operator' => 'siigo'])
            ->assertOk()
            ->assertJson(['payroll_operator' => 'siigo']);
    }
}
