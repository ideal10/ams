<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.password.confirm'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/ConfirmPassword'));
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $this->get(route('admin.password.confirm'))->assertRedirect(route('admin.login'));
    }

    public function test_password_can_be_confirmed(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.password.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.password.confirm.store'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');
    }

    public function test_a_user_without_email_confirms_their_own_password_only(): void
    {
        AdminUser::factory()->superAdmin()->create(['email' => null, 'password' => 'clave-del-otro']);
        $user = AdminUser::factory()->superAdmin()->create(['email' => null, 'password' => 'mi-clave']);

        $this->actingAs($user, 'admin')->post(route('admin.password.confirm.store'), ['password' => 'clave-del-otro'])
            ->assertSessionHasErrors('password');

        $this->actingAs($user, 'admin')->post(route('admin.password.confirm.store'), ['password' => 'mi-clave'])
            ->assertSessionHasNoErrors();
    }
}
