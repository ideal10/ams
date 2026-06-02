<?php

namespace Tests\Public\Unit;

use App\Public\Models\PublicUser;
use Database\Factories\PublicUserFactory;
use Tests\TestCase;

class PublicUserModelTest extends TestCase
{
    public function test_public_user_model_contract_matches_auth_configuration(): void
    {
        $user = new PublicUser;

        $this->assertSame('public_users', $user->getTable());
        $this->assertContains('email', $user->getFillable());
        $this->assertContains('identification_number', $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertContains('remember_token', $user->getHidden());
        $this->assertSame(PublicUser::class, config('auth.providers.public_users.model'));
        $this->assertSame('public_users', config('auth.guards.public.provider'));
    }

    public function test_public_user_factory_makes_current_model(): void
    {
        $user = PublicUserFactory::new()->make();

        $this->assertInstanceOf(PublicUser::class, $user);
        $this->assertNotEmpty($user->name);
        $this->assertNotEmpty($user->email);
        $this->assertNotEmpty($user->password);
    }
}
