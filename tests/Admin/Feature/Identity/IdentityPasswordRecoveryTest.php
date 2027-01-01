<?php

namespace Tests\Admin\Feature\Identity;

use App\Http\Controllers\Identity\AuthorizeController;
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
        // The same page for every address: it promises the mail only if the address is right.
        $this->get($this->issuer('password/sent'))->assertOk()->assertSee('Revise su correo')->assertSee('Si el correo está bien escrito, le llegará un enlace');
    }

    public function test_an_account_with_a_password_gets_the_link_without_writing_it(): void
    {
        $this->post($this->issuer('password/forgot'), ['email' => 'ana@acme.test'])
            ->assertRedirect(route('identity.password.sent'));

        Notification::assertSentTo($this->account, IdentityResetPassword::class);
    }

    public function test_the_support_account_gets_the_same_answer_and_no_mail(): void
    {
        $this->account->forceFill(['is_support' => true])->save();

        $this->post($this->issuer('password/forgot'), ['email' => 'ana@acme.test'])
            ->assertRedirect(route('identity.password.sent'));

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

    public function test_one_address_gets_five_links_an_hour_and_a_whole_building_is_not_stopped(): void
    {
        foreach (range(1, 30) as $person) {
            $this->post($this->issuer('password/forgot'), ['email' => "nobody{$person}@acme.test"])
                ->assertRedirect(route('identity.password.sent'));
        }

        foreach (range(1, 5) as $attempt) {
            $this->post($this->issuer('password/forgot'), ['email' => 'nobody@acme.test'])->assertSessionHasNoErrors();
        }

        $this->post($this->issuer('password/forgot'), ['email' => 'Nobody@acme.test'])->assertSessionHasErrors('email');
    }

    public function test_writing_an_address_another_way_does_not_send_more_links(): void
    {
        foreach (['aná@acme.test', 'ańa@acme.test', "an\u{200B}a@acme.test", 'ａna@acme.test'] as $email) {
            foreach (['password/forgot', 'register'] as $page) {
                $this->post($this->issuer($page), ['email' => $email])->assertSessionHasErrors('email');
            }
        }

        Notification::assertNothingSent();
        $this->assertSame(1, IdentityAccount::query()->count());
    }

    public function test_writing_an_address_another_way_does_not_give_more_tries_to_sign_in(): void
    {
        foreach (['aná@acme.test', 'ańa@acme.test', 'añá@acme.test', 'ǎna@acme.test', 'ānā@acme.test'] as $email) {
            $this->post($this->issuer('login'), ['email' => $email, 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->post($this->issuer('login'), ['email' => 'ana\u{0301}@acme.test', 'password' => 'password']);
        $this->post($this->issuer('login'), ['email' => 'anä@acme.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('identity');
    }

    public function test_changing_the_password_closes_the_other_sessions(): void
    {
        $this->actingAs($this->account, 'identity')->withSession([AuthorizeController::SESSION_AUTH_TIME => now()->getTimestamp()]);
        $this->account->forceFill(['password_changed_at' => now()->addMinute()])->save();

        $this->authorize()->assertRedirect(route('identity.login'));
        $this->assertGuest('identity');
    }

    public function test_a_session_as_old_as_the_password_is_still_good(): void
    {
        $now = now();
        $this->account->forceFill(['password_changed_at' => $now])->save();
        $this->actingAs($this->account, 'identity')->withSession([AuthorizeController::SESSION_AUTH_TIME => $now->getTimestamp()]);

        $this->assertArrayHasKey('code', $this->redirectQuery($this->authorize()));
    }

    public function test_the_mail_greets_someone_without_a_name(): void
    {
        $account = IdentityAccount::factory()->create(['name' => '']);

        (new IdentityResetPassword('token'))->toMail($account)->assertSeeInHtml('¡Hola!')->assertSeeInText('¡Hola!');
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
        $this->assertNotNull($account->password_changed_at);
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
            'document_number' => '52123456',
        ]);
    }
}
