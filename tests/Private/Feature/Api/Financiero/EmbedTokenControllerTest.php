<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Enums\IdType;
use App\Models\FinancieroServicePrincipal;
use App\Private\Models\PrivateUser;
use Database\Factories\FinancieroServicePrincipalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'name' => 'Existing User',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);
    }

    public function test_requires_username_and_name(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_syncs_private_user_from_financiero_identity_fields(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
            'identification_number' => '123456789',
            'email' => 'unmirrored@example.com',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);

        $this->assertDatabaseHas('private_users', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
            'identification_type' => IdType::BLANK->value,
            'identification_number' => '123456789',
            'email' => 'unmirrored@example.com',
        ]);
    }

    public function test_syncs_private_user_without_optional_identity_fields(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login'], 'financiero_service');

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);

        $this->assertDatabaseHas('private_users', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
            'identification_number' => null,
            'email' => null,
        ]);
    }
}
