<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthAccessToken;
use App\Notifications\IdentityResetPassword;
use App\Services\Identity\SigningKey;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;

class SupportAccountTest extends EntityAccessTestCase
{
    private const EMAIL = 'soporte@ideal.test';

    public function test_granting_creates_the_only_support_account(): void
    {
        $this->artisan('identity:support', ['email' => ' Soporte@Ideal.test', '--grant' => true])->assertSuccessful();

        $support = $this->support();
        $this->assertSame(['Soporte Ideal 10', true, true, false], [$support->name, $support->is_support, $support->is_active, $support->hasPassword()]);
        $this->assertNotNull($support->email_verified_at);
        $this->assertSame(1, Activity::query()->where('event', 'support_granted')->count());

        $this->artisan('identity:support', ['email' => self::EMAIL, '--grant' => true])->expectsOutputToContain('already')->assertSuccessful();
        $this->artisan('identity:support', ['email' => 'otro@ideal.test', '--grant' => true])->expectsOutputToContain(self::EMAIL)->assertFailed();
        $this->assertSame(1, IdentityAccount::query()->where('is_support', true)->count());
    }

    public function test_granting_drops_the_password_a_person_had_and_refuses_links(): void
    {
        $this->financieroUser([], $this->account);
        $this->artisan('identity:support', ['email' => $this->account->email, '--grant' => true])->assertFailed();
        $this->assertFalse($this->account->refresh()->is_support);

        IdentityFinancieroUser::query()->delete();
        $this->artisan('identity:support', ['email' => $this->account->email, '--grant' => true])->assertSuccessful();
        $this->assertFalse($this->account->refresh()->hasPassword());
    }

    public function test_it_takes_one_action_on_the_support_account(): void
    {
        $this->artisan('identity:support', ['email' => self::EMAIL])->assertFailed();
        $this->artisan('identity:support', ['email' => self::EMAIL, '--grant' => true, '--revoke' => true])->assertFailed();
        $this->artisan('identity:support', ['email' => 'nada', '--grant' => true])->assertFailed();
        $this->artisan('identity:support', ['email' => $this->account->email, '--send-link' => true])->assertFailed();
        $this->artisan('identity:support', ['email' => $this->account->email, '--revoke' => true])->assertFailed();
        $this->assertTrue($this->account->refresh()->is_active);
    }

    public function test_only_the_console_mails_its_link_and_the_password_is_long(): void
    {
        Notification::fake();
        $this->artisan('identity:support', ['email' => self::EMAIL, '--grant' => true])->assertSuccessful();

        $this->post($this->issuer('password/forgot'), ['email' => self::EMAIL]);
        Notification::assertNothingSent();

        $this->artisan('identity:support', ['email' => self::EMAIL, '--send-link' => true])->assertSuccessful();
        $token = Notification::sent($this->support(), IdentityResetPassword::class)->sole()->token;
        $save = fn (string $password) => $this->post($this->issuer('password/reset'), ['token' => $token, 'email' => self::EMAIL, 'password' => $password, 'password_confirmation' => $password]);

        $save('corta-12345')->assertSessionHasErrors('password');
        $save('una-clave-bien-larga')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('una-clave-bien-larga', $this->support()->password));
    }

    public function test_a_link_mailed_before_the_grant_no_longer_works(): void
    {
        $token = Password::broker('identity_accounts')->createToken($this->account);

        $this->artisan('identity:support', ['email' => $this->account->email, '--grant' => true])->assertSuccessful();

        $this->post($this->issuer('password/reset'), ['token' => $token, 'email' => $this->account->email, 'password' => 'una-clave-bien-larga', 'password_confirmation' => 'una-clave-bien-larga'])
            ->assertSessionHasErrors(['password' => 'El enlace ya no es válido. Pida uno nuevo.']);
        $this->assertFalse($this->account->refresh()->hasPassword());
        $this->assertGuest('identity');
    }

    public function test_it_enters_any_entity_and_each_entry_is_recorded(): void
    {
        $this->artisan('identity:support', ['email' => self::EMAIL, '--grant' => true]);
        $this->signInAs($this->support());

        $code = $this->redirectQuery($this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('User-Agent', 'Firefox')->authorize())['code'];

        $entry = Activity::query()->where('event', 'support_entry')->sole();
        $this->assertTrue($entry->subject->is($this->entity));
        $this->assertTrue($entry->causer->is($this->support()));
        $this->assertSame(['203.0.113.9', 'Firefox'], [$entry->properties->get('ip'), $entry->properties->get('user_agent')]);

        $claims = (new SigningKey)->verify($this->exchange($code)->json('id_token'));
        $this->assertTrue($claims['support']);
        $this->assertArrayNotHasKey('financiero_user', $claims);
    }

    public function test_it_neither_links_users_nor_asks_for_approval(): void
    {
        $this->artisan('identity:support', ['email' => self::EMAIL, '--grant' => true]);
        $this->financieroVerifies(self::ANA);
        $this->signInAs($this->support());

        $this->verify()->assertForbidden();
        $this->post($this->issuer('entities/'.$this->entity->getKey().'/request'))->assertForbidden();
    }

    public function test_revoked_it_does_not_enter(): void
    {
        $this->artisan('identity:support', ['email' => self::EMAIL, '--grant' => true]);
        $this->signInAs($this->support());
        $this->exchange($this->redirectQuery($this->authorize())['code'])->assertOk();
        $code = $this->redirectQuery($this->authorize())['code'];

        $this->artisan('identity:support', ['email' => self::EMAIL, '--revoke' => true])->assertSuccessful();

        $this->assertSame([false, false], [$this->support()->is_support, $this->support()->is_active]);
        $this->assertSame(0, OAuthAccessToken::query()->whereNull('revoked_at')->count());
        $this->exchange($code)->assertJson(['error' => 'invalid_grant']);
        $this->signInAs($this->support());
        $this->assertSame('login_required', $this->redirectQuery($this->authorize(['prompt' => 'none']))['error']);
        $this->assertSame(1, Activity::query()->where('event', 'support_revoked')->count());
    }

    private function support(): IdentityAccount
    {
        return IdentityAccount::query()->where('email', self::EMAIL)->sole();
    }
}
