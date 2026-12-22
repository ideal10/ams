<?php

namespace Tests\Office\Feature;

use App\Models\IdentityAccount;
use App\Models\IdentityMembership;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\Hash;
use Tests\TenantTestCase;

class LinkOfficeUsersToIdentityAccountsTest extends TenantTestCase
{
    public function test_office_users_get_central_accounts_with_their_password_and_roles(): void
    {
        $user = OfficeUser::factory()->withRole(RoleName::Auditor)->create([
            'name' => 'Ana Pérez',
            'email' => 'Ana@Acme.test',
            'password' => 'secret-password',
        ]);

        $this->artisan('identity:link-office-users', ['entity' => 'testing'])->assertSuccessful();

        $account = IdentityAccount::query()->where('email', 'ana@acme.test')->sole();
        $membership = IdentityMembership::query()->where('identity_account_id', $account->getKey())->sole();

        $this->assertSame('Ana Pérez', $account->name);
        $this->assertTrue(Hash::check('secret-password', $account->password));
        $this->assertSame($user->getKey(), $membership->office_user_id);
        $this->assertSame([RoleName::Auditor->value], $membership->roles);
        $this->assertSame($this->tenant->entityRecord()->sole()->getKey(), $membership->entity_id);
        $this->assertNull($account->email_verified_at);
    }

    public function test_an_existing_account_is_linked_and_keeps_its_password(): void
    {
        $account = IdentityAccount::factory()->create(['email' => 'ana@acme.test', 'password' => 'central-password']);
        OfficeUser::factory()->create(['email' => 'ana@acme.test', 'password' => 'office-password']);

        $this->artisan('identity:link-office-users', ['entity' => 'testing'])->assertSuccessful();

        $this->assertSame(1, IdentityAccount::query()->count());
        $this->assertTrue(Hash::check('central-password', $account->fresh()->password));
        $this->assertSame(1, $account->memberships()->count());
    }

    public function test_users_without_an_email_are_skipped(): void
    {
        OfficeUser::factory()->create(['email' => null]);

        $this->artisan('identity:link-office-users', ['entity' => 'testing'])
            ->expectsOutputToContain('skipped (no email)')
            ->assertSuccessful();

        $this->assertSame(0, IdentityAccount::query()->count());
    }

    public function test_running_it_again_refreshes_roles_and_deactivates_removed_users(): void
    {
        $kept = OfficeUser::factory()->withoutRoles()->create(['email' => 'kept@acme.test']);
        $removed = OfficeUser::factory()->create(['email' => 'removed@acme.test']);
        $this->artisan('identity:link-office-users', ['entity' => 'testing'])->assertSuccessful();

        $kept->assignRole(RoleName::Auditor->value);
        $removed->delete();
        $this->artisan('identity:link-office-users', ['entity' => 'testing'])->assertSuccessful();

        $this->assertSame([RoleName::Auditor->value], IdentityMembership::query()->where('office_user_id', $kept->getKey())->sole()->roles);
        $this->assertFalse(IdentityMembership::query()->where('office_user_id', $removed->getKey())->sole()->is_active);
        $this->assertSame(2, IdentityAccount::query()->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        OfficeUser::factory()->create(['email' => 'ana@acme.test']);

        $this->artisan('identity:link-office-users', ['entity' => 'testing', '--dry-run' => true])
            ->expectsOutputToContain('account created')
            ->assertSuccessful();

        $this->assertSame(0, IdentityAccount::query()->count());
    }

    public function test_an_entity_without_a_tenant_fails(): void
    {
        $this->artisan('identity:link-office-users', ['entity' => 'nope'])->assertFailed();
    }
}
