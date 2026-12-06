<?php

namespace Tests\Counter\Unit;

use App\Counter\Models\CounterUser;
use Tests\TestCase;

class CounterUserModelTest extends TestCase
{
    public function test_counter_user_model_contract_matches_auth_configuration(): void
    {
        $user = new CounterUser;

        $this->assertSame('counter_users', $user->getTable());
        $this->assertContains('email', $user->getFillable());
        $this->assertContains('identification_number', $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertContains('remember_token', $user->getHidden());
        $this->assertSame(CounterUser::class, config('auth.providers.counter_users.model'));
        $this->assertSame('counter_users', config('auth.guards.counter.provider'));
    }

    public function test_counter_user_factory_makes_current_model(): void
    {
        $user = CounterUser::factory()->make();

        $this->assertInstanceOf(CounterUser::class, $user);
        $this->assertNotEmpty($user->name);
        $this->assertNotEmpty($user->email);
        $this->assertNotEmpty($user->password);
    }
}
