<?php

namespace Tests\Office\Feature;

use App\Models\FinancieroServicePrincipal;
use App\Office\Services\Financiero\MintFinancieroServiceToken;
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
            ['property-tax:read', 'property-tax:write', 'payroll:read', 'payroll:write', 'embed-login:write', 'content:read'],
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
            ->putJson('/office/api/financiero/payroll/operator-setting', ['payroll_operator' => 'siigo'])
            ->assertOk()
            ->assertJson(['payroll_operator' => 'siigo']);
    }

    public function test_the_replaced_token_works_for_a_day_and_the_new_one_from_then_on(): void
    {
        $health = function (string $token): int {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->getJson('/office/api/financiero/health')->status();
        };
        $mint = app(MintFinancieroServiceToken::class);

        $first = $mint($this->tenant);
        $second = $mint($this->tenant);
        $this->assertSame([200, 200], [$health($first), $health($second)]);

        // A third one an hour later gives the first no more time.
        $this->travel(1)->hours();
        $third = $mint($this->tenant);
        $this->travel(MintFinancieroServiceToken::OVERLAP_HOURS - 1)->hours();
        $this->travel(1)->minutes();
        $this->assertSame([403, 200, 200], [$health($first), $health($second), $health($third)]);

        $this->travel(1)->hours();
        $this->assertSame([403, 403, 200], [$health($first), $health($second), $health($third)]);

        // The expired ones are gone after the next one.
        $mint($this->tenant);
        $this->assertSame(2, FinancieroServicePrincipal::where('tenant_id', $this->tenant->id)->sole()->tokens()->count());
    }
}
