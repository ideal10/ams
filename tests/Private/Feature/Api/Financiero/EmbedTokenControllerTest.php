<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Enums\IdType;
use App\Models\FinancieroServicePrincipal;
use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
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
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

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

    public function test_forbids_token_without_embed_login_ability(): void
    {
        // Regression test: any financiero_service token used to be able to mint an embed
        // login for arbitrary/new PrivateUsers regardless of its granted abilities.
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        PrivateUser::create([
            'name' => 'Existing User',
            'username' => 'existing',
            'password' => 'irrelevant',
        ]);

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'existing',
            'name' => 'Existing User',
        ]);

        $response->assertForbidden();
    }

    public function test_financiero_api_routes_are_rate_limited(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        PrivateUser::create([
            'name' => 'Existing User',
            'username' => 'existing',
            'password' => 'irrelevant',
        ]);

        $payload = ['username' => 'existing', 'name' => 'Existing User'];

        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/private/api/financiero/embed-tokens', $payload)->assertOk();
        }

        $this->postJson('/private/api/financiero/embed-tokens', $payload)->assertTooManyRequests();
    }

    public function test_requires_username_and_name(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $response = $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_syncs_private_user_from_financiero_identity_fields(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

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
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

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

    public function test_new_embed_users_get_the_configured_default_role(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        config(['private.embed_default_role' => RoleName::Auditor->value]);

        $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'brand-new',
            'name' => 'Brand New',
        ])->assertOk();

        $user = PrivateUser::where('username', 'brand-new')->firstOrFail();

        $this->assertSame([RoleName::Auditor->value], $user->getRoleNames()->all());
    }

    public function test_existing_embed_users_keep_their_roles(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        config(['private.embed_default_role' => RoleName::SuperAdmin->value]);

        $user = PrivateUser::factory()->withRole(RoleName::HumanResources)->create(['username' => 'veteran']);

        $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'veteran',
            'name' => $user->name,
        ])->assertOk();

        $this->assertSame([RoleName::HumanResources->value], $user->fresh()->getRoleNames()->all());
    }

    public function test_new_embed_users_are_created_without_a_password(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $this->postJson('/private/api/financiero/embed-tokens', [
            'username' => 'no-password',
            'name' => 'No Password',
        ])->assertOk();

        $this->assertNull(PrivateUser::where('username', 'no-password')->firstOrFail()->password);
    }

    public function test_response_tells_financiero_the_roles_and_permissions_of_the_user(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $user = PrivateUser::factory()->withRole(RoleName::BillingClerk)->create(['username' => 'clerk']);

        $this->postJson('/private/api/financiero/embed-tokens', ['username' => 'clerk', 'name' => $user->name])
            ->assertOk()
            ->assertJsonPath('user.username', 'clerk')
            ->assertJsonPath('roles', [RoleName::BillingClerk->value])
            ->assertJsonFragment(['permissions' => $user->catalogPermissions()])
            ->assertJsonMissing([Permission::RolesManage->value]);
    }

    public function test_a_user_without_roles_gets_a_token_and_no_permissions(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        config(['private.embed_default_role' => null]);

        $this->postJson('/private/api/financiero/embed-tokens', ['username' => 'bare', 'name' => 'Bare'])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonPath('roles', [])
            ->assertJsonPath('permissions', []);
    }
}
