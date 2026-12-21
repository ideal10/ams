<?php

namespace Tests\Counter\Feature;

use Database\Factories\Counter\Models\CounterUserFactory;
use Illuminate\Support\Facades\Auth;
use Tests\TenantTestCase;

class AuthenticatedSessionControllerTest extends TenantTestCase
{
    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get(route('counter.login'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('auth/Login'));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = CounterUserFactory::new()->create([
            'email' => 'jdoe@example.com',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('counter.login.store'), [
            'email' => 'jdoe@example.com',
            'password' => 'password',
        ]);

        $this->assertTrue(Auth::guard('counter')->check());
        $this->assertTrue(Auth::guard('counter')->user()->is($user));
        $response->assertRedirect(route('counter.home'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        CounterUserFactory::new()->create([
            'email' => 'jdoe@example.com',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post(route('counter.login.store'), [
            'email' => 'jdoe@example.com',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest('counter');
        $response->assertRedirect();
        $response->assertSessionHas('counter.error');
    }

    public function test_users_can_logout(): void
    {
        $user = CounterUserFactory::new()->create();

        $response = $this->actingAs($user, 'counter')
            ->post(route('counter.logout'));

        $this->assertGuest('counter');
        $response->assertRedirect(route('counter.home'));
    }

    public function test_a_wrong_password_answers_in_spanish_and_sign_in_is_throttled(): void
    {
        $user = CounterUserFactory::new()->create(['email' => 'limit@example.com', 'password' => bcrypt('password')]);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('counter.login.store'), ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHas('counter.error', 'El correo o la contraseña no son correctos.');
        }

        $this->post(route('counter.login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Demasiados intentos de inicio de sesión. Espere un minuto e inténtelo de nuevo.']);
        $this->assertFalse(Auth::guard('counter')->check());
    }
}
