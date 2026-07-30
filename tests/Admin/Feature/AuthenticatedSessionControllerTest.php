<?php

namespace Tests\Admin\Feature;

use Database\Factories\Admin\Models\AdminUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthenticatedSessionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('auth/Login'));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = AdminUserFactory::new()->create([
            'username' => 'jdoe',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('admin.login.store'), [
            'username' => 'jdoe',
            'password' => 'password',
        ]);

        $this->assertTrue(Auth::guard('admin')->check());
        $this->assertTrue(Auth::guard('admin')->user()->is($user));
        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        AdminUserFactory::new()->create([
            'username' => 'jdoe',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('admin.login.store'), [
            'username' => 'jdoe',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest('admin');
        $response->assertRedirect();
        $response->assertSessionHas('admin.error');
    }
}
