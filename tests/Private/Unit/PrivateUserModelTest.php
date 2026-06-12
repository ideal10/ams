<?php

namespace Tests\Private\Unit;

use App\Private\Models\PrivateUser;
use Database\Factories\PrivateUserFactory;
use Tests\TenantTestCase;

class PrivateUserModelTest extends TenantTestCase
{
    public function test_private_user_model_contract_matches_auth_configuration(): void
    {
        $user = new PrivateUser;

        $this->assertSame('private_users', $user->getTable());
        $this->assertSame(['name', 'username', 'password'], $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertSame(PrivateUser::class, config('auth.providers.private_users.model'));
        $this->assertSame('private_users', config('auth.guards.private.provider'));
    }

    public function test_private_user_factory_makes_current_model(): void
    {
        $user = PrivateUserFactory::new()->make();

        $this->assertInstanceOf(PrivateUser::class, $user);
        $this->assertNotEmpty($user->username);
        $this->assertNotEmpty($user->name);
        $this->assertNotEmpty($user->password);
    }
}
