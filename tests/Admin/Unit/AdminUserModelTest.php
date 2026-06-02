<?php

namespace Tests\Admin\Unit;

use App\Admin\Models\AdminUser;
use Database\Factories\Admin\Models\AdminUserFactory;
use Tests\TestCase;

class AdminUserModelTest extends TestCase
{
    public function test_admin_user_model_contract_matches_auth_configuration(): void
    {
        $user = new AdminUser;

        $this->assertSame('admin_users', $user->getTable());
        $this->assertSame(['name', 'username', 'password'], $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertSame(AdminUser::class, config('auth.providers.admin_users.model'));
        $this->assertSame('admin_users', config('auth.guards.admin.provider'));
    }

    public function test_admin_user_factory_makes_current_model(): void
    {
        $user = AdminUserFactory::new()->make();

        $this->assertInstanceOf(AdminUser::class, $user);
        $this->assertNotEmpty($user->name);
        $this->assertNotEmpty($user->username);
        $this->assertNotEmpty($user->password);
    }
}
