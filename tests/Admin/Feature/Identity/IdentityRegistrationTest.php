<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\IdentityAccount;
use App\Notifications\IdentityResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

class IdentityRegistrationTest extends IdentityIssuerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_the_sign_in_page_leads_to_the_registration(): void
    {
        $this->get($this->issuer('login'))->assertOk()->assertSee(route('identity.register'), false)->assertSee('¿Primera vez? Cree su cuenta');
        $this->get($this->issuer('register'))->assertOk()->assertViewIs('identity.register');
    }

    public function test_a_new_email_gets_an_account_that_can_do_nothing_and_the_link(): void
    {
        $this->register('NEW@acme.test');

        $account = IdentityAccount::query()->where('email', 'new@acme.test')->sole();
        $this->assertFalse($account->hasPassword());
        $this->assertNull($account->email_verified_at);
        $this->assertNull($account->document_number);
        Notification::assertSentTo($account, IdentityResetPassword::class);
    }

    public function test_every_email_gets_the_same_answer(): void
    {
        $inactive = IdentityAccount::factory()->inactive()->create(['email' => 'gone@acme.test']);
        $support = IdentityAccount::factory()->create(['email' => 'support@acme.test']);
        $support->forceFill(['is_support' => true])->save();

        foreach (['new@acme.test', 'ana@acme.test', 'gone@acme.test', 'support@acme.test'] as $email) {
            $this->register($email);
        }

        Notification::assertSentTo($this->account, IdentityResetPassword::class);
        Notification::assertNotSentTo([$inactive, $support], IdentityResetPassword::class);
        $this->assertSame(1, IdentityAccount::query()->where('email', 'ana@acme.test')->count());
    }

    public function test_the_link_asks_for_the_name_and_the_number_once(): void
    {
        $account = $this->newAccount();

        $this->get($this->issuer('password/reset/'.$this->token($account)).'?email='.$account->email)
            ->assertOk()->assertSee('Nombre completo')->assertSee('sin dígito de verificación');

        $this->useLink($account, ['name' => ' Ana Pérez ', 'document_number' => '52.123.456-1'])
            ->assertRedirect(route('identity.home'));

        $account->refresh();
        $this->assertSame('Ana Pérez', $account->name);
        $this->assertSame('52123456', $account->document_number);
        $this->assertNotNull($account->email_verified_at);
        $this->assertAuthenticatedAs($account, 'identity');

        $entry = Activity::query()->where('event', 'number_registered')->sole();
        $this->assertSame('new@acme.test · …3456', $entry->properties->get('label'));
        $this->assertSame('127.0.0.1', $entry->properties->get('ip'));

        $this->get($this->issuer('password/reset/'.$this->token($account)).'?email='.$account->email)
            ->assertOk()->assertDontSee('Nombre completo');
        $this->useLink($account, ['name' => 'Otra', 'document_number' => '99888777'])->assertRedirect(route('identity.home'));

        $this->assertSame(['Ana Pérez', '52123456'], [$account->refresh()->name, $account->document_number]);
    }

    public function test_a_number_that_cannot_be_anyones_is_refused_and_nothing_is_saved(): void
    {
        $account = $this->newAccount();

        foreach (['', '0', '111111', 'N/A'] as $number) {
            $this->useLink($account, ['document_number' => $number])->assertSessionHasErrors('document_number');
        }
        $this->useLink($account, ['name' => ''])->assertSessionHasErrors('name');

        $this->assertNull($account->refresh()->document_number);
        $this->assertFalse($account->hasPassword());
        $this->assertGuest('identity');
    }

    public function test_an_older_link_no_longer_works(): void
    {
        $account = $this->newAccount();
        $older = $this->token($account);
        $this->token($account);

        $this->useLink($account, token: $older)->assertSessionHasErrors(['password' => 'El enlace ya no es válido. Pida uno nuevo.']);
    }

    public function test_without_a_good_link_the_answer_says_nothing_about_the_account(): void
    {
        $this->newAccount();

        foreach (['new@acme.test', 'nobody@acme.test'] as $email) {
            $this->post($this->issuer('password/reset'), ['token' => 'x', 'email' => $email])
                ->assertSessionHasErrors(['password' => 'El enlace ya no es válido. Pida uno nuevo.'])
                ->assertSessionDoesntHaveErrors(['name', 'document_number']);
        }
    }

    public function test_one_mailbox_registers_two_numbers_a_day(): void
    {
        foreach (['x@acme.test', 'x+1@acme.test'] as $email) {
            $this->useLink(IdentityAccount::factory()->create(['email' => $email]), ['document_number' => '52123456'])->assertSessionHasNoErrors();
        }

        $this->useLink(IdentityAccount::factory()->create(['email' => 'x+2@acme.test']), ['document_number' => '52123456'])
            ->assertSessionHasErrors('document_number');
    }

    public function test_writing_the_mailbox_another_way_does_not_escape_its_limit(): void
    {
        foreach (['x+1@acme.test' => 'x+1@acme.test', 'x+2@acme.test' => 'ẋ+2@acme.test', 'x+3@acme.test' => 'ẍ+3@acme.test'] as $email => $written) {
            $response = $this->useLink(IdentityAccount::factory()->create(['email' => $email]), ['email' => $written]);
        }

        $response->assertSessionHasErrors();
        $this->assertSame(2, IdentityAccount::query()->whereNotNull('document_number')->count() + (int) ! IdentityAccount::query()->where('email', 'x+2@acme.test')->sole()->document_number);
    }

    /**
     * Checking a link is slow only for an email that was sent one, so without
     * this anyone could ask for a link and then measure who has an account.
     */
    public function test_a_wrong_link_takes_the_same_time_whether_or_not_the_email_has_an_account(): void
    {
        $waits = [];
        $this->app->bind(Timebox::class, function () use (&$waits): Timebox {
            return new class($waits) extends Timebox
            {
                public function __construct(private array &$waits) {}

                protected function usleep(int $microseconds): void
                {
                    $this->waits[] = $microseconds;
                }
            };
        });
        $this->token($this->newAccount());

        foreach (['new@acme.test', 'ana@acme.test', 'nobody@acme.test'] as $number => $email) {
            $this->get($this->issuer('password/reset/wrong').'?email='.$email)->assertViewHas('valid', false);
            $this->post($this->issuer('password/reset'), ['token' => 'wrong', 'email' => $email]);
            $this->assertCount(2 * ($number + 1), $waits);
        }
    }

    public function test_one_network_registers_many_people_up_to_the_days_limit(): void
    {
        config(['identity.numbers_per_ip_per_day' => 30]);

        foreach (range(1, 30) as $person) {
            $this->useLink(IdentityAccount::factory()->create(), ['document_number' => (string) (52123400 + $person)])->assertSessionHasNoErrors();
        }

        $this->useLink(IdentityAccount::factory()->create())->assertSessionHasErrors('document_number');
    }

    /**
     * Anyone with IPv6 has more addresses than there are numbers to look up.
     */
    public function test_changing_address_inside_an_ipv6_network_does_not_escape_the_days_limit(): void
    {
        config(['identity.numbers_per_ip_per_day' => 2]);

        foreach (range(1, 2) as $person) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$person}"])->useLink(IdentityAccount::factory()->create())->assertSessionHasNoErrors();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::3'])->useLink(IdentityAccount::factory()->create())->assertSessionHasErrors('document_number');
    }

    private function register(string $email): void
    {
        $this->post($this->issuer('register'), ['email' => $email])
            ->assertRedirect(route('identity.password.sent'))
            ->assertSessionHasNoErrors();
    }

    private function newAccount(): IdentityAccount
    {
        return IdentityAccount::factory()->unverified()->create(['name' => '', 'email' => 'new@acme.test', 'password' => null]);
    }

    private function token(IdentityAccount $account): string
    {
        return Password::broker('identity_accounts')->createToken($account);
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function useLink(IdentityAccount $account, array $fields = [], ?string $token = null): TestResponse
    {
        return $this->post($this->issuer('password/reset'), [
            'token' => $token ?? $this->token($account),
            'email' => $account->email,
            'name' => 'Ana Pérez',
            'document_number' => '52123456',
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
            ...$fields,
        ]);
    }
}
