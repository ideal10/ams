<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinancieroBridgeTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tenantIds = [];

    protected function tearDown(): void
    {
        foreach ($this->tenantIds as $tenantId) {
            Tenant::find($tenantId)?->delete();
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function makeTenant(array $data = []): Tenant
    {
        $id = (string) Str::ulid();
        $this->tenantIds[] = $id;

        $tenant = Tenant::create(['id' => $id, 'name' => 'Bridge Tenant'] + $data);

        // Financiero identifies the tenant by its domain's first label.
        $tenant->domains()->create(['domain' => strtolower($id).'.localhost']);

        return $tenant;
    }

    private function actAsAdmin(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    public function test_guests_cannot_reach_the_bridge_pages(): void
    {
        $tenant = $this->makeTenant();

        $this->get(route('admin.financiero-bridge.index'))->assertRedirect();
        $this->post(route('admin.financiero-bridge.check', $tenant))->assertRedirect();
        $this->post(route('admin.financiero-bridge.mint-token', $tenant))->assertRedirect();
        $this->put(route('admin.financiero-bridge.api-token', $tenant))->assertRedirect();
    }

    public function test_index_reports_presence_without_leaking_secrets(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant([
            'financiero_api_token' => 'super-secret-outbound',
        ]);
        $bare = $this->makeTenant();

        $response = $this->get(route('admin.financiero-bridge.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('financiero-bridge/Index', false)->has('tenants')->where('defaultHost', 'localhost'));

        $rows = collect($response->inertiaProps('tenants'))->keyBy('id');

        $this->assertTrue($rows[$tenant->id]['has_api_token']);
        $this->assertFalse($rows[$bare->id]['has_api_token']);
        $this->assertStringNotContainsString('super-secret-outbound', $response->getContent());
    }

    public function test_mint_token_returns_the_new_token_once_and_keeps_one_principal(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant();

        $payload = ['scheme' => 'https', 'host' => 'ams.test', 'port' => 443];

        $first = $this->postJson(route('admin.financiero-bridge.mint-token', $tenant), $payload)->assertOk();
        $second = $this->postJson(route('admin.financiero-bridge.mint-token', $tenant), $payload)->assertOk();

        $this->assertNotSame($first->json('token'), $second->json('token'));
        $this->assertSame(
            'php ams-configure --scheme="https" --host="ams.test" --port="443" --token="'.$second->json('token').'"',
            $second->json('ams_configure_command'),
        );
        $this->assertSame(1, FinancieroServicePrincipal::where('tenant_id', $tenant->id)->count());

        $index = $this->get(route('admin.financiero-bridge.index'));
        $this->assertStringNotContainsString($second->json('token'), $index->getContent());
    }

    public function test_mint_token_validates_the_target_connection(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant();

        $this->postJson(route('admin.financiero-bridge.mint-token', $tenant), ['scheme' => 'ftp', 'port' => 0])
            ->assertJsonValidationErrors(['scheme', 'host', 'port']);
    }

    public function test_api_token_can_be_set_and_is_never_echoed_back(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant();
        $token = str_repeat('a1b2', 8);

        $this->putJson(route('admin.financiero-bridge.api-token', $tenant), ['token' => $token])
            ->assertOk()
            ->assertExactJson(['has_api_token' => true]);

        $this->assertSame($token, $tenant->fresh()->financiero_api_token);

        $index = $this->get(route('admin.financiero-bridge.index'));
        $this->assertStringNotContainsString($token, $index->getContent());
    }

    public function test_api_token_rejects_missing_or_short_values(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant(['financiero_api_token' => 'existing-token-value']);

        $this->putJson(route('admin.financiero-bridge.api-token', $tenant), [])->assertJsonValidationErrors('token');
        $this->putJson(route('admin.financiero-bridge.api-token', $tenant), ['token' => 'short'])->assertJsonValidationErrors('token');

        $this->assertSame('existing-token-value', $tenant->fresh()->financiero_api_token);
    }

    public function test_check_connectivity_reports_success(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant(['financiero_api_token' => 'outbound']);
        Http::fake(['*/api/health' => Http::response(['status' => 'ok'])]);

        $this->postJson(route('admin.financiero-bridge.check', $tenant))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['latency_ms']);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer outbound'));
    }

    public function test_check_connectivity_reports_failure(): void
    {
        $this->actAsAdmin();
        $tenant = $this->makeTenant(['financiero_api_token' => 'wrong']);
        Http::fake(['*/api/health' => Http::response(['error' => 'Invalid bearer token'], 401)]);

        $this->postJson(route('admin.financiero-bridge.check', $tenant))
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonStructure(['message']);
    }
}
