<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Private\Models\PrivateUser;
use Database\Factories\FinancieroServicePrincipalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class EmbedTokenControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_mints_token_for_existing_private_user(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        PrivateUser::create([
            'name' => 'Existing User',
            'username' => 'existing',
            'password' => 'irrelevant',
        ]);

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'existing',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);
    }

    public function test_requires_password_to_sync_unmirrored_user(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_syncs_private_user_from_financiero_when_credentials_verify(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        Http::fake([
            '*/verify-credentials' => Http::response([
                'username' => 'unmirrored',
                'name' => 'Unmirrored User',
            ]),
        ]);

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
            'password' => 'correct-password',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);

        $this->assertDatabaseHas('private_users', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
        ]);
    }

    public function test_rejects_sync_when_financiero_rejects_credentials(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        Http::fake([
            '*/verify-credentials' => Http::response(['error' => 'Invalid credentials'], 401),
        ]);

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
            'password' => 'wrong-password',
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseMissing('private_users', ['username' => 'unmirrored']);
    }
}
