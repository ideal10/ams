<?php

namespace Tests\Admin\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\AdminUser;
use App\Notifications\AdminResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * "¿Olvidaste tu contraseña?" in the Admin: by username, with the link sent
 * to the account's email.
 */
class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $this->get(route('admin.password.request'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/ForgotPassword'));
    }

    public function test_reset_password_link_can_be_requested_by_username(): void
    {
        Notification::fake();

        $user = AdminUser::factory()->withEmail()->create(['username' => 'ana']);

        $this->post(route('admin.password.email'), ['username' => '  ANA '])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('admin.status', 'Te enviamos al correo de tu cuenta el enlace para restablecer tu contraseña.');

        Notification::assertSentTo($user, AdminResetPassword::class);
    }

    public function test_an_unknown_username_gets_an_error(): void
    {
        Notification::fake();

        $this->post(route('admin.password.email'), ['username' => 'nadie'])
            ->assertSessionHasErrors(['username' => 'No encontramos ningún usuario con ese nombre.']);

        Notification::assertNothingSent();
    }

    public function test_a_user_without_email_gets_an_error(): void
    {
        Notification::fake();

        AdminUser::factory()->create(['username' => 'sincorreo', 'email' => null]);

        $this->post(route('admin.password.email'), ['username' => 'sincorreo'])
            ->assertSessionHasErrors(['username' => 'Este usuario no tiene un correo registrado. Pide a un administrador que restablezca tu contraseña.']);

        Notification::assertNothingSent();
    }

    public function test_the_email_is_not_accepted_instead_of_the_username(): void
    {
        Notification::fake();

        $user = AdminUser::factory()->withEmail()->create();

        $this->post(route('admin.password.email'), ['email' => $user->email])
            ->assertSessionHasErrors('username');

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = AdminUser::factory()->withEmail()->mustChangePassword()->create();

        $this->post(route('admin.password.email'), ['username' => $user->username]);

        Notification::assertSentTo($user, AdminResetPassword::class, function (AdminResetPassword $notification) use ($user) {
            $this->get(route('admin.password.reset', $notification->token))->assertOk();

            $this->post(route('admin.password.store'), [
                'token' => $notification->token,
                'username' => $user->username,
                'password' => 'nueva-clave-123',
                'password_confirmation' => 'nueva-clave-123',
            ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.login'));

            return true;
        });

        $user->refresh();
        $this->assertTrue(Hash::check('nueva-clave-123', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_the_reset_screen_fills_in_the_username_from_a_valid_link(): void
    {
        Notification::fake();

        $user = AdminUser::factory()->withEmail('ana@example.com')->create(['username' => 'ana']);

        $this->post(route('admin.password.email'), ['username' => 'ana']);

        Notification::assertSentTo($user, AdminResetPassword::class, function (AdminResetPassword $notification) {
            $this->get(route('admin.password.reset', ['token' => $notification->token, 'email' => 'ana@example.com']))
                ->assertInertia(fn (Assert $page) => $page->component('auth/ResetPassword')->where('username', 'ana'));

            $this->get(route('admin.password.reset', ['token' => 'token-falso', 'email' => 'ana@example.com']))
                ->assertInertia(fn (Assert $page) => $page->where('username', null));

            return true;
        });
    }

    public function test_the_password_is_not_reset_for_another_username(): void
    {
        Notification::fake();

        $user = AdminUser::factory()->withEmail()->create();
        AdminUser::factory()->withEmail()->create(['username' => 'otro']);

        $this->post(route('admin.password.email'), ['username' => $user->username]);

        Notification::assertSentTo($user, AdminResetPassword::class, function (AdminResetPassword $notification) {
            $this->post(route('admin.password.store'), [
                'token' => $notification->token,
                'username' => 'otro',
                'password' => 'nueva-clave-123',
                'password_confirmation' => 'nueva-clave-123',
            ])->assertSessionHasErrors('username');

            return true;
        });
    }

    public function test_the_reset_mail_has_the_site_look_and_a_working_link(): void
    {
        Notification::fake();

        $user = AdminUser::factory()->withEmail('ana@example.com')->create(['name' => 'Ana', 'username' => 'ana']);

        $this->post(route('admin.password.email'), ['username' => 'ana']);

        Notification::assertSentTo($user, AdminResetPassword::class, function (AdminResetPassword $notification) use ($user) {
            $mail = $notification->toMail($user);
            $link = route('admin.password.reset', ['token' => $notification->token, 'email' => 'ana@example.com']);

            $this->assertInstanceOf(ResetPasswordMail::class, $mail);
            $this->assertTrue($mail->hasTo('ana@example.com'));
            $mail->assertHasSubject('Restablece tu contraseña de IDEAL.10')
                ->assertSeeInHtml('¡Hola, Ana!')
                ->assertSeeInHtml($link, false)
                ->assertSeeInHtml('vence en 60 minutos')
                ->assertSeeInText($link, false);

            return true;
        });
    }

    public function test_the_reset_mail_follows_the_account_language(): void
    {
        $user = AdminUser::factory()->withEmail('ana@example.com')->create(['locale' => 'en']);

        $this->assertSame('en', (new AdminResetPassword('token'))->toMail($user)->locale);
    }
}
