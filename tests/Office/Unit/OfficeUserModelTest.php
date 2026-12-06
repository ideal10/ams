<?php

namespace Tests\Office\Unit;

use App\Office\Models\OfficeUser;
use Tests\TestCase;

class OfficeUserModelTest extends TestCase
{
    public function test_office_user_model_contract_matches_auth_configuration(): void
    {
        $user = new OfficeUser;

        $this->assertSame('office_users', $user->getTable());
        $this->assertSame(['name', 'username', 'identification_type', 'identification_number', 'email', 'password'], $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertSame(OfficeUser::class, config('auth.providers.office_users.model'));
        $this->assertSame('office_users', config('auth.guards.private.provider'));
    }

    public function test_office_user_factory_makes_current_model(): void
    {
        $user = OfficeUser::factory()->make();

        $this->assertInstanceOf(OfficeUser::class, $user);
        $this->assertNotEmpty($user->username);
        $this->assertNotEmpty($user->name);
        $this->assertNotEmpty($user->password);
    }
}
