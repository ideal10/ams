<?php

namespace Tests\Private\Unit;

use App\Private\Models\PrivateUser;
use Tests\TestCase;

class PrivateUserModelTest extends TestCase
{
    public function test_private_user_model_contract_matches_auth_configuration(): void
    {
        $user = new PrivateUser;

        $this->assertSame('private_users', $user->getTable());
        $this->assertSame(['name', 'username', 'identification_type', 'identification_number', 'email', 'password'], $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertSame(PrivateUser::class, config('auth.providers.private_users.model'));
        $this->assertSame('private_users', config('auth.guards.private.provider'));
    }

    public function test_private_user_factory_makes_current_model(): void
    {
        $user = PrivateUser::factory()->make();

        $this->assertInstanceOf(PrivateUser::class, $user);
        $this->assertNotEmpty($user->username);
        $this->assertNotEmpty($user->name);
        $this->assertNotEmpty($user->password);
    }
}
