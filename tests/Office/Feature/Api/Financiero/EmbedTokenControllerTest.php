<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Enums\IdType;
use App\Models\FinancieroServicePrincipal;
use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use Database\Factories\FinancieroServicePrincipalFactory;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class EmbedTokenControllerTest extends TenantTestCase
{
    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_mints_token_for_existing_office_user(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        OfficeUser::create([
            'name' => 'Existing User',
            'username' => 'existing',
            'password' => 'irrelevant',
        ]);

        $response = $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'existing',
            'name' => 'Existing User',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);
    }

    public function test_forbids_token_without_embed_login_ability(): void
    {
        // Regression test: any financiero_service token used to be able to mint an embed
        // login for arbitrary/new OfficeUsers regardless of its granted abilities.
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        OfficeUser::create([
            'name' => 'Existing User',
            'username' => 'existing',
            'password' => 'irrelevant',
        ]);

        $response = $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'existing',
            'name' => 'Existing User',
        ]);

        $response->assertForbidden();
    }

    public function test_financiero_api_routes_are_rate_limited(): void
    {
        // A real token, as the attempts limiter ahead of auth does not count valid ones.
        $token = $this->principal->createToken('financiero', ['embed-login:write'])->plainTextToken;

        OfficeUser::create([
            'name' => 'Existing User',
            'username' => 'existing',
            'password' => 'irrelevant',
        ]);

        $payload = ['username' => 'existing', 'name' => 'Existing User'];

        $this->withToken($token)->postJson('/office/api/financiero/embed-tokens', $payload)->assertOk();
        RateLimiter::increment(md5('financiero-api'.$this->principal->id), amount: 598);
        $this->withToken($token)->postJson('/office/api/financiero/embed-tokens', $payload)->assertOk();

        $this->withToken($token)->postJson('/office/api/financiero/embed-tokens', $payload)->assertTooManyRequests();
    }

    public function test_requires_username_and_name(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $response = $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_syncs_office_user_from_financiero_identity_fields(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $response = $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
            'identification_number' => '123456789',
            'email' => 'unmirrored@example.com',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);

        $this->assertDatabaseHas('office_users', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
            'identification_type' => IdType::BLANK->value,
            'identification_number' => '123456789',
            'email' => 'unmirrored@example.com',
        ]);
    }

    public function test_syncs_office_user_without_optional_identity_fields(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $response = $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
        ]);

        $response->assertOk()->assertJsonStructure(['token']);

        $this->assertDatabaseHas('office_users', [
            'username' => 'unmirrored',
            'name' => 'Unmirrored User',
            'identification_number' => null,
            'email' => null,
        ]);
    }

    public function test_an_existing_user_without_an_identification_gets_financieros(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');
        $incomplete = OfficeUser::factory()->create(['username' => 'incomplete', 'identification_number' => null]);
        $complete = OfficeUser::factory()->create(['username' => 'complete', 'identification_number' => '1010']);

        foreach ([$incomplete, $complete] as $user) {
            $this->postJson('/office/api/financiero/embed-tokens', [
                'username' => $user->username,
                'name' => $user->name,
                'identification_number' => '2020',
            ])->assertOk();
        }

        $this->assertSame('2020', $incomplete->fresh()->identification_number);
        $this->assertSame('1010', $complete->fresh()->identification_number);
    }

    public function test_new_embed_users_get_the_configured_default_role(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        config(['office.embed_default_role' => RoleName::Auditor->value]);

        $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'brand-new',
            'name' => 'Brand New',
        ])->assertOk();

        $user = OfficeUser::where('username', 'brand-new')->firstOrFail();

        $this->assertSame([RoleName::Auditor->value], $user->getRoleNames()->all());
    }

    public function test_existing_embed_users_keep_their_roles(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        config(['office.embed_default_role' => RoleName::SuperAdmin->value]);

        $user = OfficeUser::factory()->withRole(RoleName::HumanResources)->create(['username' => 'veteran']);

        $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'veteran',
            'name' => $user->name,
        ])->assertOk();

        $this->assertSame([RoleName::HumanResources->value], $user->fresh()->getRoleNames()->all());
    }

    public function test_new_embed_users_are_created_without_a_password(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $this->postJson('/office/api/financiero/embed-tokens', [
            'username' => 'no-password',
            'name' => 'No Password',
        ])->assertOk();

        $this->assertNull(OfficeUser::where('username', 'no-password')->firstOrFail()->password);
    }

    public function test_response_tells_financiero_the_roles_and_permissions_of_the_user(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        $user = OfficeUser::factory()->withRole(RoleName::BillingClerk)->create(['username' => 'clerk']);

        $this->postJson('/office/api/financiero/embed-tokens', ['username' => 'clerk', 'name' => $user->name])
            ->assertOk()
            ->assertJsonPath('user.username', 'clerk')
            ->assertJsonPath('roles', [RoleName::BillingClerk->value])
            ->assertJsonFragment(['permissions' => $user->catalogPermissions()])
            ->assertJsonMissing([Permission::RolesManage->value]);
    }

    public function test_a_user_without_roles_gets_a_token_and_no_permissions(): void
    {
        Sanctum::actingAs($this->principal, ['embed-login:write'], 'financiero_service');

        config(['office.embed_default_role' => null]);

        $this->postJson('/office/api/financiero/embed-tokens', ['username' => 'bare', 'name' => 'Bare'])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonPath('roles', [])
            ->assertJsonPath('permissions', []);
    }
}
