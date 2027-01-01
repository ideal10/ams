<?php

namespace Tests\Admin\Feature\Identity;

use App\Http\Controllers\Identity\EntityAccessController;
use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use App\Services\Identity\FinancieroUserLinks;
use App\Services\Identity\LinkOutcome;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;

class EntityAccessTest extends EntityAccessTestCase
{
    public function test_the_pages_need_a_signed_in_account(): void
    {
        $this->get($this->issuer('/'))->assertRedirect(route('identity.login'));
        $this->get(route('identity.entities.show', $this->entity))->assertRedirect(route('identity.login'));
        $this->verify()->assertRedirect(route('identity.login'));
    }

    public function test_an_account_that_did_not_prove_its_email_or_give_a_number_only_gets_the_link(): void
    {
        $copiedFromOffice = IdentityAccount::factory()->create(['document_number' => '52123456']);
        $withoutNumber = IdentityAccount::factory()->create(['password_changed_at' => now()]);
        $this->financieroUser();

        foreach ([$copiedFromOffice, $withoutNumber] as $account) {
            $this->signInAs($account);
            $this->get($this->issuer('/'))->assertOk()->assertViewIs('identity.confirm')->assertSee($account->email)->assertDontSee('Alcaldía de Acme');
            $this->get(route('identity.entities.show', $this->entity))->assertViewIs('identity.confirm');
            $this->verify()->assertViewIs('identity.confirm');
        }

        $this->assertNull(IdentityFinancieroUser::query()->sole()->identity_account_id);
    }

    public function test_the_list_gives_each_entity_and_its_state_and_nothing_about_the_user(): void
    {
        $this->financieroUser();
        // The same person twice in one entity is one row.
        $this->financieroUser(['financiero_user_id' => 8, 'username' => 'ANA2']);
        $linked = $this->openEntity(['name' => 'Concejo de Acme']);
        $this->financieroUser(['entity_id' => $linked->getKey(), 'document' => '0'], $this->account);
        $inactive = $this->openEntity(['name' => 'Personería']);
        $this->financieroUser(['entity_id' => $inactive->getKey(), 'is_active' => false]);
        $closed = Entity::factory()->create(['name' => 'Hospital cerrado']);
        OAuthClient::factory()->create(['entity_id' => $closed->getKey()]);
        $this->financieroUser(['entity_id' => $closed->getKey()]);

        $response = $this->signInAs($this->account)->get($this->issuer('/'))->assertOk();

        $this->assertSame(
            ['Alcaldía de Acme' => 'pending', 'Concejo de Acme' => 'linked'],
            $response->viewData('rows')->mapWithKeys(fn (array $row): array => [$row['client']->entity->name => $row['state']])->all(),
        );
        $response->assertSee('ana@acme.test')->assertSee('https://acme.financiero.test/identity/login', false)
            ->assertSee('Personería')->assertDontSee('Hospital cerrado')
            ->assertDontSee('APEREZ')->assertDontSee('ANA2')->assertDontSee('apérez@acme.gov.co');

        $this->get(route('identity.entities.show', $closed))->assertNotFound();
        $this->verify($closed)->assertNotFound();
    }

    public function test_once_someone_proved_a_number_it_shows_nothing_to_another_account(): void
    {
        $this->financieroUser();
        $second = $this->openEntity(['name' => 'Concejo de Acme']);
        $ofAna = $this->financieroUser(['entity_id' => $second->getKey()]);
        $other = $this->person();

        $this->assertCount(2, $this->signInAs($other)->get($this->issuer('/'))->viewData('rows'));

        $ofAna->update(['identity_account_id' => $this->account->getKey(), 'linked_at' => now(), 'linked_by' => 'password']);

        $this->signInAs($other)->get($this->issuer('/'))->assertSee('No encontramos entidades con su número de identificación')->assertViewHas('rows', fn ($rows) => $rows->isEmpty());
        $this->assertCount(2, $this->signInAs($this->account)->get($this->issuer('/'))->viewData('rows'));

        // A later link of the other account, chosen by hand, does not take the list from the first.
        $third = $this->openEntity();
        $this->financieroUser(['entity_id' => $third->getKey(), 'linked_at' => now()->addMinute()], $other);
        $this->assertCount(3, $this->signInAs($this->account)->get($this->issuer('/'))->viewData('rows'));
    }

    public function test_without_entities_to_choose_the_page_does_not_send_anybody_to_a_list(): void
    {
        $this->signInAs($this->account);
        $this->get($this->issuer('/'))->assertSee('Elija su entidad en la lista.');

        OAuthClient::query()->where('entity_id', $this->entity->getKey())->delete();

        $this->get($this->issuer('/'))->assertDontSee('Elija su entidad en la lista.')->assertSee('Todavía no hay entidades para elegir');
    }

    public function test_the_page_of_an_entity_is_the_same_whether_or_not_the_number_is_there(): void
    {
        $this->signInAs($this->account);
        $page = fn (): string => preg_replace('/name="_token" value="[^"]*"/', '', $this->get(route('identity.entities.show', $this->entity))->assertOk()->getContent());

        $without = $page();
        $this->financieroUser();

        $this->assertSame($without, $page());
    }

    public function test_the_old_password_links_the_user(): void
    {
        $this->financieroUser();
        $this->financieroVerifies(self::ANA);

        $this->signInAs($this->account)->verify()
            ->assertRedirect(route('identity.home'))
            ->assertSessionHas('identity.status', 'Verificó Alcaldía de Acme. Ya puede abrir su Financiero con esta cuenta.');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://acme.financiero.test/api/identity-verify'
            && $request->hasHeader('Authorization', 'Bearer client-secret')
            && $request->data() === ['username' => 'aperez', 'password' => 'su clave vieja']);

        $row = IdentityFinancieroUser::query()->sole();
        $this->assertSame([$this->account->getKey(), 'password'], [$row->identity_account_id, $row->linked_by]);
        $this->assertNotNull($row->linked_at);

        $entry = Activity::query()->where('event', 'access_linked')->sole();
        $this->assertSame('APEREZ → ana@acme.test', $entry->properties->get('label'));
        $this->assertSame('…3456', $entry->properties->get('number'));
        $this->assertTrue($entry->subject->is($this->entity));
        $this->assertTrue($entry->causer->is($this->account));
    }

    public function test_an_entity_chosen_by_hand_works_before_the_import_knows_the_user(): void
    {
        $this->financieroVerifies(self::ANA);

        $this->signInAs($this->account)->verify()->assertRedirect(route('identity.home'));

        $this->assertSame($this->account->getKey(), IdentityFinancieroUser::query()->where('financiero_user_id', 7)->value('identity_account_id'));
    }

    public function test_verifying_again_refreshes_the_document(): void
    {
        $this->financieroUser(['document' => '52123456'], $this->account);
        $this->financieroVerifies(self::ANA);

        $this->signInAs($this->account)->verify()->assertSessionHasNoErrors();

        $this->assertSame('52.123.456', IdentityFinancieroUser::query()->sole()->document);
        $this->assertSame(0, Activity::query()->where('event', 'access_linked')->count());
    }

    public function test_wrong_credentials_get_one_answer_and_are_limited(): void
    {
        $this->financieroVerifies(null);
        $this->signInAs($this->account);

        foreach (range(1, 5) as $attempt) {
            $this->verify()->assertSessionHasErrors(['password' => 'El usuario o la contraseña no coinciden.']);
        }

        $this->financieroVerifies(self::ANA);
        $this->verify()->assertSessionHasErrors(['password' => 'Demasiados intentos. Espere 15 minutos e inténtelo de nuevo.']);
        $this->assertSame(0, IdentityFinancieroUser::query()->whereNotNull('identity_account_id')->count());

        $this->travel(16)->minutes();
        $this->signInAs($this->account)->verify()->assertSessionHasNoErrors();
    }

    public function test_one_username_is_limited_across_accounts(): void
    {
        $this->financieroVerifies(null);

        foreach (range(1, 20) as $attempt) {
            $this->signInAs($this->person())->verify(username: $attempt % 2 ? 'APEREZ ' : 'aperez')->assertSessionHasErrors(['password' => 'El usuario o la contraseña no coinciden.']);
        }

        $this->signInAs($this->person())->verify()->assertSessionHasErrors(['password' => 'Demasiados intentos. Espere 60 minutos e inténtelo de nuevo.']);
    }

    public function test_writing_a_username_another_way_does_not_escape_its_limit(): void
    {
        $this->financieroVerifies(null);

        foreach (range(1, 20) as $attempt) {
            $this->signInAs($this->person())->verify(username: ['APÉREZ', 'a.perez', "a\u{200B}perez", 'ａperez'][$attempt % 4]);
        }

        $this->signInAs($this->person())->verify()->assertSessionHasErrors(['password' => 'Demasiados intentos. Espere 60 minutos e inténtelo de nuevo.']);
    }

    /**
     * Financiero removes these before looking for the user, so each one is
     * another try at the same user. They are sent as typed.
     */
    public function test_text_that_financiero_removes_from_a_username_does_not_escape_its_limit(): void
    {
        $this->financieroVerifies(null);
        $written = ["ap'erez", 'ape--rez', 'aperez#', 'ape[rez', 'ape\\rez', 'ape==rez', 'apeDROP  TABLErez', 'apeselect * fromrez', 'ape<script>rez', 'apeDELETE <script>FROMrez'];

        foreach ([...$written, ...$written] as $username) {
            $this->signInAs($this->person())->verify(username: $username)->assertSessionHasErrors(['password' => 'El usuario o la contraseña no coinciden.']);
        }

        Http::assertSent(fn (Request $request): bool => $request['username'] === "ap'erez");
        $this->signInAs($this->person())->verify()->assertSessionHasErrors(['password' => 'Demasiados intentos. Espere 60 minutos e inténtelo de nuevo.']);
        $this->signInAs($this->person())->verify(username: 'pruiz')->assertSessionHasErrors(['password' => 'El usuario o la contraseña no coinciden.']);
    }

    public function test_an_account_that_changed_while_financiero_answered_is_not_linked(): void
    {
        foreach ([['document_number' => '80999888'], ['is_active' => false], ['is_support' => true]] as $change) {
            $account = $this->person();
            $this->signInAs($account);
            Http::swap(new HttpFactory);
            Http::fake(function () use ($account, $change) {
                IdentityAccount::query()->whereKey($account->getKey())->update($change);

                return Http::response(['ok' => true, 'outcome' => 'verified', 'code' => null, 'retryable' => false, 'message' => '', 'user' => self::ANA]);
            });

            $this->verify()->assertSessionHasErrors('password');

            $this->assertSame(0, IdentityFinancieroUser::query()->whereNotNull('identity_account_id')->count());
        }
    }

    public function test_a_financiero_that_does_not_answer_is_not_a_failed_try(): void
    {
        $this->signInAs($this->account);

        foreach ([[500, ''], [403, ['ok' => false, 'code' => 'config.token_invalid']], [200, 'hola'], [302, '']] as [$status, $body]) {
            foreach (range(1, 2) as $attempt) {
                $this->financieroAnswers('identity-verify', $body, $status, ['Location' => 'https://acme.financiero.test/']);
                $this->verify()->assertSessionHasErrors(['password' => 'El Financiero de esta entidad no responde. Intente en unos minutos.']);
                Http::assertSentCount(1);
            }
        }

        Http::fake(fn () => throw new ConnectionException('refused'));
        $this->verify()->assertSessionHasErrors('password');

        $this->financieroVerifies(self::ANA);
        $this->verify()->assertSessionHasNoErrors();
    }

    public function test_the_password_never_travels_without_https_in_production(): void
    {
        $this->client->update(['redirect_uris' => ['http://acme.financiero.test/identity/callback']]);
        Http::fake();
        $this->signInAs($this->account);
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app['env'] = 'production';

        $this->verify()->assertSessionHasErrors('password');

        Http::assertNothingSent();
    }

    public function test_a_right_password_with_another_number_does_not_link(): void
    {
        $this->signInAs($this->account);

        foreach (['80999888', '0', ''] as $document) {
            $this->financieroVerifies([...self::ANA, 'document' => $document]);
            $response = $this->verify()->assertSessionHasErrors('password');
            $this->assertStringContainsString('tiene otro número de identificación', $response->baseResponse->getSession()->get('errors')->first('password'));
        }

        $this->assertSame(0, IdentityFinancieroUser::query()->whereNotNull('identity_account_id')->count());
    }

    public function test_an_inactive_or_support_user_in_the_answer_is_refused(): void
    {
        $this->signInAs($this->account);

        foreach ([['active' => false], ['id' => 1]] as $wrong) {
            $this->financieroVerifies([...self::ANA, ...$wrong]);
            $this->verify()->assertSessionHasErrors(['password' => 'El Financiero de esta entidad no responde. Intente en unos minutos.']);
        }

        $this->assertSame(0, IdentityFinancieroUser::query()->count());
    }

    public function test_a_user_of_another_account_with_the_same_number_stays_there(): void
    {
        $other = $this->person();
        // Approved while Financiero had a wrong number, corrected since.
        foreach (['52123456', '0'] as $stored) {
            IdentityFinancieroUser::query()->delete();
            $this->financieroUser(['document' => $stored], $other);
            $this->financieroVerifies(self::ANA);

            $response = $this->signInAs($this->account)->verify()->assertSessionHasErrors('password');

            $this->assertStringContainsString('ya está vinculado a otra cuenta', $response->baseResponse->getSession()->get('errors')->first('password'));
            $this->assertSame($other->getKey(), IdentityFinancieroUser::query()->sole()->identity_account_id);
        }
    }

    public function test_a_user_that_changed_hands_passes_to_the_new_person(): void
    {
        $before = $this->person('80999888');
        $this->financieroUser(['document' => '80999888'], $before);
        $this->financieroVerifies(self::ANA);

        $this->signInAs($this->account)->verify()->assertSessionHasNoErrors();

        $row = IdentityFinancieroUser::query()->sole();
        $this->assertSame([$this->account->getKey(), '52123456'], [$row->identity_account_id, $row->document_number]);
        $this->assertSame($before->getKey(), Activity::query()->where('event', 'access_linked')->sole()->properties->get('previous_account_id'));

        // An operator's approval never takes a user from someone.
        $links = app(FinancieroUserLinks::class);
        $this->assertSame(LinkOutcome::TakenByAnother, $links->link($before, $this->entity, [...self::ANA, 'document' => '80999888'], IdentityFinancieroUser::LINKED_BY_APPROVAL));
    }

    public function test_an_account_has_one_user_in_each_entity(): void
    {
        $this->financieroUser(['financiero_user_id' => 20], $this->account);
        $this->financieroVerifies(self::ANA);

        $this->signInAs($this->account)->verify()->assertSessionHasErrors(['password' => 'Ya tiene un usuario en esta entidad.']);

        $this->assertNull(IdentityFinancieroUser::query()->where('financiero_user_id', 7)->value('identity_account_id'));
    }

    public function test_the_old_password_is_kept_nowhere(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });
        $this->financieroAnswers('identity-verify', '', 500);

        $response = $this->signInAs($this->account)->verify()->assertSessionHasErrors('password');

        $this->assertNotSame([], $logged);
        $this->assertStringNotContainsString('su clave vieja', implode($logged).json_encode($response->baseResponse->getSession()->all()));
        $this->assertSame('aperez', $response->baseResponse->getSession()->getOldInput('username'));
    }

    public function test_someone_who_created_the_account_on_the_way_is_offered_to_go_on(): void
    {
        $this->financieroUser();
        $this->authorize()->assertRedirect(route('identity.login'));

        $this->post($this->issuer('password/reset'), [
            'token' => Password::broker('identity_accounts')->createToken($this->account),
            'email' => $this->account->email,
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertRedirect(route('identity.home'))->assertSessionHas(EntityAccessController::SESSION_CAME_FROM, $this->client->getKey());

        $this->get($this->issuer('/'))->assertSee('Venía de')->assertSee('Financiero · Alcaldía de Acme')
            ->assertViewHas('cameFrom', fn (array $cameFrom): bool => $cameFrom['url'] === route('identity.entities.show', $this->entity));
    }
}
