<?php

namespace Tests\Admin\Feature\Identity;

use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\FinancieroAccessMail;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthAccessToken;
use App\Services\Identity\AccessRefused;
use App\Services\Identity\FinancieroUserLinks;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

class IdentityAccessAdminTest extends EntityAccessTestCase
{
    private AdminUser $operator;

    private IdentityAccessRequest $accessRequest;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->operator = AdminUser::factory()->withPermissions('identity-access.view', 'identity-access.update')->create();
        $this->accessRequest = IdentityAccessRequest::factory()->create([
            'identity_account_id' => $this->account->getKey(),
            'entity_id' => $this->entity->getKey(),
            'message' => 'Tesorera, 300 123 4567',
        ]);
        $this->actingAs($this->operator, 'admin');
    }

    public function test_each_page_and_action_needs_its_permission(): void
    {
        $link = $this->financieroUser(['financiero_user_id' => 30], $this->person('80999888'));
        $pages = [route('admin.identity-access.index'), route('admin.identity-access.show', $this->accessRequest), route('admin.identity-access.account', $this->account)];
        $actions = [
            ['post', route('admin.identity-access.refresh', $this->accessRequest)],
            ['post', route('admin.identity-access.approve', $this->accessRequest)],
            ['post', route('admin.identity-access.refuse', $this->accessRequest)],
            ['patch', route('admin.identity-access.number', $this->account)],
            ['delete', route('admin.identity-access.unlink', $link)],
        ];

        $this->actingAs(AdminUser::factory()->create(), 'admin');
        foreach ($pages as $page) {
            $this->get($page)->assertForbidden();
        }

        $this->actingAs(AdminUser::factory()->withPermissions('identity-access.view')->create(), 'admin');
        foreach ($pages as $page) {
            $this->get($page)->assertOk();
        }
        foreach ($actions as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
    }

    public function test_the_list_shows_open_requests_oldest_first_and_searches_accounts(): void
    {
        $older = IdentityAccessRequest::factory()->create(['created_at' => now()->subDay()]);
        $expired = IdentityAccessRequest::factory()->expired()->create();
        $this->financieroUser(['username' => 'APEREZ'], $this->account);

        $this->get(route('admin.identity-access.index'))->assertInertia(fn (Assert $page) => $page
            ->component('identity-access/Index')
            ->where('requests', fn ($rows): bool => $rows->pluck('id')->all() === [$older->id, $this->accessRequest->id])
            ->where('requests.1.entity', 'Alcaldía de Acme')
            ->where('accounts', null));
        $this->get(route('admin.identity-access.index', ['status' => 'expired']))->assertInertia(fn (Assert $page) => $page
            ->has('requests', 1)->where('requests.0.id', $expired->id)->where('requests.0.status', 'expired'));

        foreach (['ana@acme', 'Ana P', '52.123.456', 'apere'] as $text) {
            $this->get(route('admin.identity-access.index', ['q' => $text]))->assertInertia(fn (Assert $page) => $page
                ->has('accounts', 1)->where('accounts.0.id', $this->account->getKey())->where('accounts.0.entities', ['Alcaldía de Acme (APEREZ)']));
        }
    }

    public function test_a_request_suggests_users_and_marks_what_differs(): void
    {
        $this->financieroUser(['financiero_user_id' => 2, 'document' => '52123465', 'name' => 'Zoila', 'username' => 'SIMILAR', 'email' => null]);
        $this->financieroUser(['financiero_user_id' => 3, 'document' => '0', 'name' => 'PEREZ GOMEZ ANA', 'username' => 'NOMBRE', 'email' => null]);
        $this->financieroUser(['financiero_user_id' => 4, 'document' => '1', 'name' => 'Otra', 'username' => 'CORREO', 'email' => 'ANA@acme.test']);
        $this->financieroUser(['financiero_user_id' => 5, 'name' => 'Ana Perez', 'username' => 'NUMERO', 'email' => 'otro@acme.test'], $other = $this->person());
        $this->financieroUser(['financiero_user_id' => 6, 'document' => '70000000', 'name' => 'Nadie', 'username' => 'PROBADO']);
        $this->financieroUser(['financiero_user_id' => 8, 'document' => '71111112', 'name' => 'Pedro Ruiz', 'username' => 'PRUIZ']);
        $this->financieroUser(['entity_id' => Entity::factory()->create()->getKey(), 'username' => 'OTRAENTIDAD']);
        $this->accessRequest->update(['proved_financiero_user_id' => 6]);

        $this->get(route('admin.identity-access.show', $this->accessRequest))->assertInertia(fn (Assert $page) => $page
            ->component('identity-access/Request')
            ->where('request.proved', 'PROBADO')
            ->where('request.message', 'Tesorera, 300 123 4567')
            ->where('account.number', '52123456')
            ->where('sameNumber.0.email', $other->email)
            ->where('users', fn ($users): bool => $users->pluck('username')->all() === ['PROBADO', 'NUMERO', 'CORREO', 'SIMILAR', 'NOMBRE'])
            ->where('users.1.differs', ['number' => false, 'name' => false, 'email' => true])
            ->where('users.1.linkedTo.email', $other->email)
            ->where('users.2.differs', ['number' => true, 'name' => true, 'email' => false]));

        $this->get(route('admin.identity-access.show', [$this->accessRequest, 'q' => 'ruiz']))->assertInertia(fn (Assert $page) => $page
            ->has('users', 1)->where('users.0.username', 'PRUIZ'));
    }

    public function test_approving_links_the_user_as_financiero_has_it_now_and_tells_the_person(): void
    {
        $this->financieroUser(['document' => '52123456', 'username' => 'VIEJO']);
        $this->financieroHas(self::ANA);

        $this->approve()->assertRedirect(route('admin.identity-access.index'))->assertSessionHas('admin.status', 'Acceso aprobado. Le avisamos a ana@acme.test.');

        $row = IdentityFinancieroUser::query()->sole();
        $this->assertSame([$this->account->getKey(), 'approval', '52.123.456', 'APEREZ'], [$row->identity_account_id, $row->linked_by, $row->document, $row->username]);
        $this->accessRequest->refresh();
        $this->assertSame(['approved', 7, $this->operator->id], [$this->accessRequest->status, $this->accessRequest->financiero_user_id, $this->accessRequest->decided_by]);
        $this->assertNotNull($this->accessRequest->decided_at);
        $this->assertTrue(Activity::query()->where('event', 'access_linked')->sole()->causer->is($this->operator));

        Mail::assertSent(FinancieroAccessMail::class, function (FinancieroAccessMail $mail): bool {
            $mail->assertHasSubject('Ya puede entrar al Financiero de Alcaldía de Acme')->assertSeeInHtml('Ir a sus entidades')->assertSeeInHtml(static::issuerUrl(), false)->assertDontSeeInHtml('APEREZ');

            return $mail->hasTo('ana@acme.test');
        });

        $this->actingAs($this->account, 'identity')->withSession(['identity.auth_time' => now()->getTimestamp()]);
        $this->assertArrayHasKey('code', $this->redirectQuery($this->authorize()));
    }

    public function test_another_number_needs_the_operators_confirmation(): void
    {
        $this->financieroUser(['document' => '0', 'name' => self::ANA['name']]);
        $this->financieroHas([...self::ANA, 'document' => '0']);

        $this->approve()->assertSessionHas('admin.error', 'Ese usuario tiene otro número. Confirma con la entidad que es la misma persona.');
        $this->assertNothingDecided();

        $response = $this->approve(['confirmed' => true]);
        $this->assertStringContainsString('Pide a la entidad que corrija el número', $response->baseResponse->getSession()->get('admin.status'));
        $this->assertSame('approved', $this->accessRequest->refresh()->status);
    }

    public function test_a_user_that_is_no_longer_the_one_shown_is_not_approved(): void
    {
        $user = $this->financieroUser(['document' => '0', 'name' => 'Ana pérez']);

        foreach ([['document' => '80999888'], ['document' => '0', 'name' => 'Pedro Ruiz']] as $now) {
            $this->financieroHas([...self::ANA, ...$now]);
            $this->approve(['confirmed' => true])->assertSessionHas('admin.error', 'Ese usuario cambió en Financiero. Actualiza los usuarios y revísalo de nuevo.');
            $this->assertNothingDecided();
        }

        // Nor one the operator never saw.
        $user->delete();
        $this->approve(['confirmed' => true])->assertSessionHas('admin.error', 'Ese usuario cambió en Financiero. Actualiza los usuarios y revísalo de nuevo.');
        $this->assertNothingDecided();
    }

    /**
     * The hourly import changes the copy while the operator still looks at
     * the old page.
     */
    public function test_a_user_imported_again_since_the_page_was_opened_is_not_approved(): void
    {
        $user = $this->financieroUser(['document' => '0', 'name' => self::ANA['name']]);
        $shown = $this->shown();
        $handedOver = [...self::ANA, 'document' => '80999888', 'name' => 'Pedro Ruiz'];
        $user->update(['document' => '80999888', 'document_number' => '80999888', 'name' => 'Pedro Ruiz']);
        $this->financieroHas($handedOver);

        $this->approve(['confirmed' => true, 'shown' => $shown])->assertSessionHas('admin.error', 'Ese usuario cambió en Financiero. Actualiza los usuarios y revísalo de nuevo.');
        $this->assertNothingDecided();

        $this->approve(['confirmed' => true, 'shown' => $this->shown()])->assertSessionHas('admin.status');
    }

    public function test_an_account_whose_number_changed_while_financiero_answered_is_not_approved(): void
    {
        $this->financieroUser();
        Http::swap(new HttpFactory);
        Http::fake(function () {
            IdentityAccount::query()->whereKey($this->account->getKey())->update(['document_number' => '80999888']);

            return Http::response($this->listed([self::ANA]));
        });

        $this->approve()->assertSessionHas('admin.error');
        $this->assertNothingDecided();
    }

    public function test_a_user_that_is_gone_inactive_or_unreachable_is_not_approved(): void
    {
        $this->financieroHas(null);
        $this->approve()->assertSessionHas('admin.error', 'Ese usuario ya no existe o está inactivo en Financiero.');
        $this->financieroHas([...self::ANA, 'active' => false]);
        $this->approve()->assertSessionHas('admin.error', 'Ese usuario ya no existe o está inactivo en Financiero.');
        $this->financieroAnswers('identity-users', '', 500);
        $this->approve()->assertSessionHas('admin.error', 'Financiero no responde. Inténtalo en unos minutos.');

        $this->assertNothingDecided();
    }

    public function test_an_existing_link_has_to_be_undone_first(): void
    {
        $other = $this->person('80999888');
        $this->financieroUser([], $other);
        $this->financieroHas(self::ANA);

        $this->approve()->assertSessionHas('admin.error', "Ese usuario está vinculado a {$other->email}. Deshaz primero ese vínculo.");
        $this->assertNothingDecided();

        IdentityFinancieroUser::query()->delete();
        $this->financieroUser(['financiero_user_id' => 20], $this->account);
        $this->approve()->assertSessionHas('admin.error', 'La cuenta ya tiene un usuario en esta entidad. Deshaz primero ese vínculo.');
        $this->assertNothingDecided();
    }

    public function test_a_decided_or_expired_request_cannot_be_decided(): void
    {
        $this->financieroHas(self::ANA);
        $this->accessRequest->update(['expires_at' => now()->subMinute()]);

        $this->approve()->assertSessionHas('admin.error', 'Esta solicitud ya se decidió o venció.');
        $this->refuse()->assertSessionHas('admin.error', 'Esta solicitud ya se decidió o venció.');
        Mail::assertNothingSent();

        $this->accessRequest->update(['expires_at' => now()->addDay()]);
        // Two operators opened it: the second still has it as open.
        $stale = IdentityAccessRequest::query()->find($this->accessRequest->id);
        $this->refuse()->assertSessionHas('admin.status');
        $this->assertThrows(fn () => app(FinancieroUserLinks::class)->approve($stale, 7, 'shown', false, $this->operator), AccessRefused::class);
        $this->assertSame(0, IdentityFinancieroUser::query()->whereNotNull('identity_account_id')->count());
    }

    public function test_an_inactive_or_support_account_is_not_approved(): void
    {
        $this->financieroHas(self::ANA);

        foreach ([['is_active' => false], ['is_active' => true, 'is_support' => true]] as $state) {
            $this->account->forceFill($state)->save();
            $this->approve()->assertSessionHas('admin.error', 'La cuenta no está activa o es la de soporte.');
        }

        $this->assertNothingDecided();
    }

    public function test_refusing_needs_a_reason_that_the_person_reads(): void
    {
        $this->refuse('')->assertSessionHasErrors('reason');
        $this->assertNothingDecided();

        $this->refuse('Llámenos al 601 234')->assertRedirect(route('admin.identity-access.index'));

        $this->accessRequest->refresh();
        $this->assertSame(['refused', 'Llámenos al 601 234', $this->operator->id], [$this->accessRequest->status, $this->accessRequest->reason, $this->accessRequest->decided_by]);
        $this->assertSame('Llámenos al 601 234', Activity::query()->where('event', 'access_refused')->sole()->properties->get('reason'));
        Mail::assertSent(FinancieroAccessMail::class, fn (FinancieroAccessMail $mail): bool => $mail->assertSeeInText('Llámenos al 601 234')->hasTo('ana@acme.test'));
    }

    public function test_the_users_can_be_read_again(): void
    {
        $this->financieroAnswers('identity-users', $this->listed([self::ANA]));

        $this->inertia('post', route('admin.identity-access.refresh', $this->accessRequest))
            ->assertSessionHas('admin.status', 'Usuarios actualizados: 1 leídos, 1 nuevos, 0 con cambios.');
        $this->assertSame('APEREZ', IdentityFinancieroUser::query()->sole()->username);

        $this->financieroAnswers('identity-users', '', 503);
        $this->inertia('post', route('admin.identity-access.refresh', $this->accessRequest))->assertSessionHas('admin.error', 'Financiero no responde. Inténtalo en unos minutos.');
    }

    public function test_undoing_a_link_stops_what_was_issued(): void
    {
        $link = $this->financieroUser([], $this->account);
        $this->actingAs($this->account, 'identity')->withSession(['identity.auth_time' => now()->getTimestamp()]);
        $tokens = $this->exchange($this->redirectQuery($this->authorize())['code'])->assertOk()->json();
        $code = $this->redirectQuery($this->authorize())['code'];

        $this->delete(route('admin.identity-access.unlink', $link))->assertSessionHasErrors('reason');
        $this->delete(route('admin.identity-access.unlink', $link), ['reason' => 'No era esa persona'])->assertSessionHas('admin.status', 'Vínculo deshecho.');

        $link->refresh();
        $this->assertSame([null, null, null], [$link->identity_account_id, $link->linked_at, $link->linked_by]);
        $this->assertNotNull(OAuthAccessToken::query()->find(OAuthAccessToken::hashToken($tokens['access_token']))->revoked_at);
        $this->exchange($code)->assertJson(['error' => 'invalid_grant']);
        $entry = Activity::query()->where('event', 'access_unlinked')->sole();
        $this->assertSame('No era esa persona', $entry->properties->get('reason'));
        $this->assertTrue($entry->causer->is($this->operator));

        $this->inertia('delete', route('admin.identity-access.unlink', $link), ['reason' => 'x'])->assertSessionHas('admin.error', 'Ese vínculo ya se deshizo.');
    }

    public function test_a_number_changes_only_without_links(): void
    {
        $url = route('admin.identity-access.number', $this->account);
        $link = $this->financieroUser([], $this->account);

        $this->inertia('patch', $url, ['document_number' => '80.999.888'])->assertSessionHas('admin.error', 'La cuenta tiene entidades vinculadas. Deshaz primero esos vínculos.');
        $link->delete();
        $this->inertia('patch', $url, ['document_number' => '000'])->assertSessionHas('admin.error', 'Ese número no es válido.');
        $this->assertSame('52123456', $this->account->refresh()->document_number);

        $this->inertia('patch', $url, ['document_number' => '80.999.888'])->assertSessionHas('admin.status');
        $this->assertSame('80999888', $this->account->refresh()->document_number);
        $this->assertSame('ana@acme.test · …3456 → …9888', Activity::query()->where('event', 'number_changed')->sole()->properties->get('label'));
    }

    public function test_the_audit_log_names_the_accounts_actions(): void
    {
        $this->financieroUser();
        $this->financieroVerifies(self::ANA);
        $this->signInAs($this->account)->verify();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.audit-logs.index', ['event' => 'access_linked']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.logs.0.eventLabel', 'Vinculó un usuario de Financiero')
                ->where('days.0.logs.0.userName', 'Ana Pérez')
                ->where('days.0.logs.0.displayLabel', 'APEREZ → ana@acme.test'));
    }

    /**
     * @param  array<string, mixed>|null  $user
     */
    private function financieroHas(?array $user): void
    {
        $this->financieroAnswers('identity-users?id=7', $this->listed($user === null ? [] : [$user]));
    }

    /**
     * @param  list<array<string, mixed>>  $users
     * @return array<string, mixed>
     */
    private function listed(array $users): array
    {
        return ['ok' => true, 'outcome' => 'listed', 'code' => null, 'retryable' => false, 'message' => 'Usuarios.', 'users' => $users, 'next' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function approve(array $data = []): TestResponse
    {
        return $this->inertia('post', route('admin.identity-access.approve', $this->accessRequest), ['financiero_user_id' => 7, 'shown' => $this->shown(), ...$data]);
    }

    /**
     * What the operator's page says of the user when it is opened now.
     */
    private function shown(): string
    {
        $user = IdentityFinancieroUser::query()->where('financiero_user_id', 7)->first();

        return $user === null ? 'never shown' : collect($this->inertia('get', route('admin.identity-access.show', [$this->accessRequest, 'q' => $user->username]))->json('props.users'))->firstWhere('id', 7)['shown'];
    }

    private function refuse(string $reason = 'No'): TestResponse
    {
        return $this->inertia('post', route('admin.identity-access.refuse', $this->accessRequest), ['reason' => $reason]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function inertia(string $method, string $url, array $data = []): TestResponse
    {
        return $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])->{$method}($url, $data);
    }

    private function assertNothingDecided(): void
    {
        $this->assertSame('pending', $this->accessRequest->refresh()->status);
        $this->assertSame(0, IdentityFinancieroUser::query()->where('identity_account_id', $this->account->getKey())->where('financiero_user_id', 7)->count());
        Mail::assertNothingSent();
    }
}
