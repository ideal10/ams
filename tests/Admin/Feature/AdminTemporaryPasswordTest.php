<?php

namespace Tests\Admin\Feature;

use App\Mail\TemporaryPasswordMail;
use App\Models\AdminUser;
use App\TemporaryPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Signing in with a temporary password (set by an admin) makes the panel
 * ask for a new one, without asking for the current password again.
 */
class AdminTemporaryPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_knows_the_user_must_change_their_password(): void
    {
        $user = AdminUser::factory()->superAdmin()->mustChangePassword()->create();

        $this->actingAs($user, 'admin')->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.mustChangePassword', true));
    }

    public function test_user_replaces_the_temporary_password(): void
    {
        $user = AdminUser::factory()->superAdmin()->mustChangePassword()->create(['password' => 'verde-1234']);

        $this->actingAs($user, 'admin')->from(route('admin.dashboard'))
            ->put(route('admin.password.replace-temporary'), [
                'password' => 'mi-clave-nueva',
                'password_confirmation' => 'mi-clave-nueva',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('mi-clave-nueva', $user->password));
    }

    public function test_the_new_password_must_differ_from_the_temporary_one(): void
    {
        $user = AdminUser::factory()->superAdmin()->mustChangePassword()->create(['password' => 'verde-1234']);

        $this->actingAs($user, 'admin')->put(route('admin.password.replace-temporary'), [
            'password' => 'verde-1234',
            'password_confirmation' => 'verde-1234',
        ])->assertSessionHasErrorsIn('temporaryPassword', 'password');

        $this->assertTrue($user->refresh()->must_change_password);
    }

    public function test_only_accounts_with_a_temporary_password_can_skip_the_current_one(): void
    {
        $user = AdminUser::factory()->superAdmin()->create();

        $this->actingAs($user, 'admin')->put(route('admin.password.replace-temporary'), [
            'password' => 'otra-clave-123',
            'password_confirmation' => 'otra-clave-123',
        ])->assertForbidden();

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_nothing_else_can_be_changed_until_the_password_is_replaced(): void
    {
        $user = AdminUser::factory()->superAdmin()->mustChangePassword()->create(['name' => 'Ana']);

        $this->actingAs($user, 'admin')->from(route('admin.profile.edit'))
            ->patch(route('admin.profile.update'), ['name' => 'Otro', 'username' => $user->username])
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('admin.status', 'Primero cambia tu clave temporal.');

        $this->actingAs($user, 'admin')
            ->patchJson(route('admin.profile.update'), ['name' => 'Otro', 'username' => $user->username])
            ->assertForbidden();

        $this->assertSame('Ana', $user->refresh()->name);
    }

    public function test_pages_still_load_and_signing_out_still_works(): void
    {
        $user = AdminUser::factory()->superAdmin()->mustChangePassword()->create();

        $this->actingAs($user, 'admin')->get(route('admin.entity-directory.index'))->assertOk();
        $this->actingAs($user, 'admin')->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_generated_passwords_are_easy_to_read_out(): void
    {
        $password = TemporaryPassword::generate();

        $this->assertMatchesRegularExpression('/^[a-z]+-\d{4}$/', $password);
    }

    public function test_the_mail_gives_the_username_password_and_login_link(): void
    {
        $user = AdminUser::factory()->withEmail('ana@example.com')->create(['name' => 'Ana', 'username' => 'ana']);

        (new TemporaryPasswordMail($user, 'verde-1234'))
            ->assertHasSubject('Tu acceso al panel de IDEAL.10')
            ->assertSeeInHtml('ana')
            ->assertSeeInHtml('verde-1234')
            ->assertSeeInHtml(route('admin.login'), false)
            ->assertSeeInText('verde-1234');

        (new TemporaryPasswordMail($user, 'rojo-5678', reset: true))
            ->assertHasSubject('Tu nueva clave temporal de IDEAL.10')
            ->assertSeeInHtml('rojo-5678');
    }
}
