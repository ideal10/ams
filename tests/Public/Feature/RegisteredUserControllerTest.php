<?php

namespace Tests\Public\Feature;

use App\Public\Models\PublicUser;
use Database\Factories\Public\Models\PublicUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class RegisteredUserControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_register_screen_can_be_rendered(): void
    {
        $response = $this->get(route('public.register'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('auth/Register'));
    }

    public function test_users_can_register(): void
    {
        $response = $this->post(route('public.register.store'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'identification_type' => 'cc',
            'identification_number' => '12345678',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('public.login'));

        $this->assertDatabaseHas('public_users', [
            'email' => 'jane@example.com',
            'identification_type' => 'cc',
            'identification_number' => '12345678',
        ]);
    }

    public function test_registration_requires_a_valid_email_format(): void
    {
        $response = $this->post(route('public.register.store'), [
            'name' => 'Jane Doe',
            'email' => 'not-an-email',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_registration_requires_a_unique_email(): void
    {
        PublicUserFactory::new()->create(['email' => 'jane@example.com']);

        $response = $this->post(route('public.register.store'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame(1, PublicUser::where('email', 'jane@example.com')->count());
    }

    public function test_registration_requires_matching_password_confirmation(): void
    {
        $response = $this->post(route('public.register.store'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'password',
            'password_confirmation' => 'different',
        ]);

        $response->assertSessionHasErrors('password');
    }
}
