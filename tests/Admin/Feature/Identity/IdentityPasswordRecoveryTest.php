<?php

namespace Tests\Admin\Feature\Identity;

use App\Http\Controllers\Identity\PasswordRecoveryController;
use App\Mail\ResetPasswordMail;
use App\Models\IdentityAccount;
use App\Notifications\IdentityResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

class IdentityPasswordRecoveryTest extends IdentityIssuerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_the_sign_in_page_links_to_the_recovery(): void
    {
        $this->get($this->issuer('login'))
            ->assertOk()
            ->assertSee('¿Olvidó su contraseña?')
            ->assertSee(route('identity.password.request'), false);

        $this->get($this->issuer('password/forgot'))->assertOk()->assertViewIs('identity.password.forgot');
    }

    public function test_an_account_without_a_password_gets_the_link_after_its_email(): void
    {
        $account = $this->accountWithoutPassword();

        $this->post($this->issuer('password/forgot'), ['email' => 'NEW@acme.test'])
            ->assertRedirect(route('identity.password.sent'));

        Notification::assertSentTo($account, IdentityResetPassword::class);
        $this->get($this->issuer('password/sent'))->assertOk()->assertSee('Revise su correo');
    }

    public function test_an_account_with_a_password_confirms_it_before_the_link_is_sent(): void
    {
        $this->post($this->issuer('password/forgot'), ['email' => 'ana@acme.test'])
            ->assertRedirect(route('identity.password.confirm'))
            ->assertSessionHas(PasswordRecoveryController::SESSION_EMAIL, 'ana@acme.test');

        Notification::assertNothingSent();

        $this->get($this->issuer('password/confirm'))->assertOk()->assertSee('ana@acme.test');

        $this->post($this->issuer('password/confirm'), ['password' => 'password'])
            ->assertRedirect(route('identity.password.sent'))
            ->assertSessionMissing(PasswordRecoveryController::SESSION_EMAIL);

        Notification::assertSentTo($this->account, IdentityResetPassword::class);
    }

    public function test_a_wrong_current_password_sends_nothing(): void
    {
        $this->post($this->issuer('password/forgot'), ['email' => 'ana@acme.test']);

        $this->post($this->issuer('password/confirm'), ['password' => 'wrong'])
            ->assertSessionHasErrors('password')
            ->assertSessionHas(PasswordRecoveryController::SESSION_EMAIL, 'ana@acme.test');

        Notification::assertNothingSent();
    }

    public function test_the_confirm_step_needs_an_email_first(): void
    {
        $this->get($this->issuer('password/confirm'))->assertRedirect(route('identity.password.request'));
        $this->post($this->issuer('password/confirm'), ['password' => 'password'])->assertRedirect(route('identity.password.request'));

        Notification::assertNothingSent();
    }

    public function test_an_unknown_or_inactive_email_gets_the_same_answer_and_no_mail(): void
    {
        IdentityAccount::factory()->inactive()->create(['email' => 'gone@acme.test', 'password' => null]);

        $this->post($this->issuer('password/forgot'), ['email' => 'nobody@acme.test'])
            ->assertRedirect(route('identity.password.sent'));
        $this->post($this->issuer('password/forgot'), ['email' => 'gone@acme.test'])
            ->assertRedirect(route('identity.password.sent'));

        Notification::assertNothingSent();
    }

    public function test_wrong_current_passwords_are_throttled(): void
    {
        $this->post($this->issuer('password/forgot'), ['email' => 'ana@acme.test']);

        foreach (range(1, 5) as $attempt) {
            $this->post($this->issuer('password/confirm'), ['password' => 'wrong']);
        }

        $this->post($this->issuer('password/confirm'), ['password' => 'password'])
            ->assertSessionHasErrors('password');

        Notification::assertNothingSent();
    }

    public function test_asking_for_links_is_throttled(): void
    {
        foreach (range(1, 6) as $attempt) {
            $this->post($this->issuer('password/forgot'), ['email' => "nobody{$attempt}@acme.test"])->assertRedirect();
        }

        $this->post($this->issuer('password/forgot'), ['email' => 'nobody@acme.test'])->assertTooManyRequests();
    }

    public function test_the_link_sets_the_password_and_signs_in(): void
    {
        $account = $this->accountWithoutPassword();
        $token = Password::broker('identity_accounts')->createToken($account);

        $this->get($this->issuer('password/reset/'.$token).'?email=new@acme.test')
            ->assertOk()
            ->assertViewHas('valid', true)
            ->assertSee('Guardar e ingresar');

        $this->post($this->issuer('password/reset'), [
            'token' => $token,
            'email' => 'new@acme.test',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertRedirect(static::issuerUrl());

        $account->refresh();
        $this->assertTrue(Hash::check('a-new-password', $account->password));
        $this->assertNotNull($account->email_verified_at);
        $this->assertAuthenticatedAs($account, 'identity');
    }

    public function test_the_new_password_needs_eight_characters_and_a_confirmation(): void
    {
        $account = $this->accountWithoutPassword();
        $token = Password::broker('identity_accounts')->createToken($account);

        $this->post($this->issuer('password/reset'), [
            'token' => $token,
            'email' => 'new@acme.test',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->post($this->issuer('password/reset'), [
            'token' => $token,
            'email' => 'new@acme.test',
            'password' => 'a-new-password',
            'password_confirmation' => 'another-password',
        ])->assertSessionHasErrors('password');

        $this->assertNull($account->fresh()->password);
        $this->assertGuest('identity');
    }

    public function test_an_invalid_token_changes_nothing(): void
    {
        $this->get($this->issuer('password/reset/not-a-token').'?email=ana@acme.test')
            ->assertOk()
            ->assertViewHas('valid', false);

        $this->post($this->issuer('password/reset'), [
            'token' => 'not-a-token',
            'email' => 'ana@acme.test',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $this->account->fresh()->password));
        $this->assertGuest('identity');
    }

    public function test_the_mail_links_to_the_issuer_reset_page(): void
    {
        $account = $this->accountWithoutPassword();

        $this->post($this->issuer('password/forgot'), ['email' => 'new@acme.test']);

        Notification::assertSentTo($account, IdentityResetPassword::class, function (IdentityResetPassword $notification) use ($account) {
            $mail = $notification->toMail($account);
            $link = route('identity.password.reset', ['token' => $notification->token, 'email' => 'new@acme.test']);

            $this->assertInstanceOf(ResetPasswordMail::class, $mail);
            $this->assertStringStartsWith(static::issuerUrl().'/password/reset/', $link);
            $this->assertTrue($mail->hasTo('new@acme.test'));
            $mail->assertHasSubject('Cree o cambie su contraseña IDEAL.10')
                ->assertSeeInHtml('¡Hola, Nueva Persona!')
                ->assertSeeInHtml('Crear mi contraseña')
                ->assertSeeInHtml($link, false)
                ->assertSeeInText($link, false);

            return true;
        });
    }

    public function test_the_tokens_use_their_own_table(): void
    {
        Password::broker('identity_accounts')->createToken($this->account);

        $this->assertDatabaseHas('identity_password_reset_tokens', ['email' => 'ana@acme.test']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ana@acme.test']);
    }

    private function accountWithoutPassword(): IdentityAccount
    {
        return IdentityAccount::factory()->unverified()->create([
            'name' => 'Nueva Persona',
            'email' => 'new@acme.test',
            'password' => null,
        ]);
    }
}
