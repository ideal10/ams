<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Models\Tenant;
use App\Office\Services\Financiero\Bridge\Contract;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\TenantFactory;
use Illuminate\Support\Str;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

class HealthControllerTest extends TenantTestCase
{
    use ReadsBridgeExamples;

    private const ENDPOINT = '/office/api/financiero/health';

    public function test_requires_a_service_token(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
    }

    public function test_reports_ok_for_the_tenant_principal(): void
    {
        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $this->tenant->id])
            ->createToken('financiero', [])->plainTextToken;

        $response = $this->withToken($token)->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('tenant', $this->tenant->id)
            ->assertJsonPath('contract', Contract::VERSION)
            ->assertJsonPath('capabilities', self::example('health_ams')['answers'][0]['body']['capabilities'])
            ->assertJsonPath('outcome', 'ready');

        $this->assertSame(self::shape(self::example('health_ams')['answers'][0]['body']), self::shape($response->json()));
    }

    public function test_rejects_a_principal_of_another_tenant(): void
    {
        $other = Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid()]));
        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $other->id])
            ->createToken('financiero', [])->plainTextToken;

        $this->withToken($token)->getJson(self::ENDPOINT)->assertForbidden();
    }

    public function test_wrong_and_missing_tokens_are_limited_before_they_are_checked(): void
    {
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->withToken('wrong-token-'.$attempt)->getJson(self::ENDPOINT)->assertForbidden()->assertJsonPath('code', 'config.token_invalid');
        }

        $this->withToken('wrong-token-31')->getJson(self::ENDPOINT)->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonPath('code', 'temporary.rate_limited');
        $this->getJson(self::ENDPOINT)->assertTooManyRequests();

        // The right token keeps its own allowance, whatever the IP has used.
        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $this->tenant->id])
            ->createToken('financiero', [])->plainTextToken;

        // Requests share one app in a test, so the guard must not keep an earlier request.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson(self::ENDPOINT)->assertOk();
    }
}
