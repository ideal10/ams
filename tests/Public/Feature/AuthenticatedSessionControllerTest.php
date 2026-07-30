<?php

namespace Tests\Public\Feature;

use Database\Factories\Public\Models\PublicUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TenantTestCase;

class AuthenticatedSessionControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get(route('public.login'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('auth/Login'));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = PublicUserFactory::new()->create([
            'email' => 'jdoe@example.com',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('public.login.store'), [
            'email' => 'jdoe@example.com',
            'password' => 'password',
        ]);

        $this->assertTrue(Auth::guard('public')->check());
        $this->assertTrue(Auth::guard('public')->user()->is($user));
        $response->assertRedirect(route('public.home'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        PublicUserFactory::new()->create([
            'email' => 'jdoe@example.com',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('public.login.store'), [
            'email' => 'jdoe@example.com',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest('public');
        $response->assertRedirect();
        $response->assertSessionHas('public.error');
    }

    public function test_users_can_logout(): void
    {
        $user = PublicUserFactory::new()->create();

        $response = $this->actingAs($user, 'public')
            ->post(route('public.logout'));

        $this->assertGuest('public');
        $response->assertRedirect(route('public.home'));
    }
}
