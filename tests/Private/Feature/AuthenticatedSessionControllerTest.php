<?php

namespace Tests\Private\Feature;

use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TenantTestCase;

class AuthenticatedSessionControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get(route('private.login'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('auth/Login'));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = PrivateUserFactory::new()->create([
            'username' => 'jdoe',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('private.login.store'), [
            'username' => 'jdoe',
            'password' => 'password',
        ]);

        $this->assertTrue(Auth::guard('private')->check());
        $this->assertTrue(Auth::guard('private')->user()->is($user));
        $response->assertRedirect(route('private.treasury.index'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        PrivateUserFactory::new()->create([
            'username' => 'jdoe',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('private.login.store'), [
            'username' => 'jdoe',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest('private');
        $response->assertRedirect();
        $response->assertSessionHas('private.error');
    }

    public function test_users_can_logout(): void
    {
        $user = PrivateUserFactory::new()->create();

        $response = $this->actingAs($user, 'private')
            ->post(route('private.logout'));

        $this->assertGuest('private');
        $response->assertRedirect(route('private.login'));
    }
}
