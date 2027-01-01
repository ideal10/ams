<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use Illuminate\Testing\TestResponse;

class AccessRequestTest extends EntityAccessTestCase
{
    public function test_the_answer_is_the_same_whether_or_not_the_person_is_there(): void
    {
        $ask = fn (IdentityAccount $account): string => str_replace($account->email, '', (string) $this->signInAs($account)->ask()
            ->assertRedirect(route('identity.entities.show', $this->entity))->baseResponse->getSession()->get('identity.status'));
        $this->financieroUser();

        $there = $ask($this->account);

        $this->assertSame('Recibimos su solicitud para Alcaldía de Acme. Le escribiremos a . Vence en 7 días.', $there);
        $this->assertSame($there, $ask($this->person('80999888')));
    }

    public function test_one_request_stays_open_for_each_entity(): void
    {
        $this->signInAs($this->account)->ask('Tesorera, 300 123');
        $this->ask('otra vez')->assertSessionHasNoErrors();

        $request = IdentityAccessRequest::query()->sole();
        $this->assertSame(['Tesorera, 300 123', null, 'pending'], [$request->message, $request->proved_financiero_user_id, $request->status]);
        $this->assertEqualsWithDelta(now()->addDays(7)->getTimestamp(), $request->expires_at->getTimestamp(), 5);

        $this->get(route('identity.entities.show', $this->entity))->assertSee('Su solicitud está en revisión')->assertDontSee('Pedir aprobación');
        $this->get($this->issuer('/'))->assertSee('En aprobación')->assertSee('Verificar');

        // Expired or refused, they may ask again.
        $this->travel(8)->days();
        $this->signInAs($this->account)->ask();
        $this->assertSame(2, IdentityAccessRequest::query()->count());
        IdentityAccessRequest::query()->update(['status' => IdentityAccessRequest::REFUSED]);
        $this->ask();
        $this->assertSame(3, IdentityAccessRequest::query()->count());
    }

    public function test_an_account_asks_ten_times_a_day(): void
    {
        IdentityAccessRequest::factory()->count(10)->create(['identity_account_id' => $this->account->getKey(), 'entity_id' => $this->entity->getKey(), 'status' => IdentityAccessRequest::REFUSED]);

        $this->signInAs($this->account)->ask()->assertSessionHasErrors('message');

        $this->travel(25)->hours();
        $this->signInAs($this->account)->ask()->assertSessionHasNoErrors();
    }

    public function test_verifying_closes_the_request(): void
    {
        $this->signInAs($this->account)->ask();
        $this->financieroVerifies(self::ANA);

        $this->verify()->assertSessionHasNoErrors();

        $this->assertSame('closed', IdentityAccessRequest::query()->sole()->status);
    }

    public function test_a_right_password_that_could_not_be_linked_goes_with_the_request(): void
    {
        $this->financieroVerifies([...self::ANA, 'document' => '0']);
        $this->signInAs($this->account)->verify();
        $this->ask();

        $this->assertSame(7, IdentityAccessRequest::query()->sole()->proved_financiero_user_id);

        // Also when the request was sent first.
        $this->financieroVerifies([...self::ANA, 'id' => 12, 'document' => '0']);
        $this->verify();
        $this->assertSame(12, IdentityAccessRequest::query()->sole()->proved_financiero_user_id);
    }

    public function test_the_proof_is_of_that_account_and_of_the_last_minutes(): void
    {
        $this->financieroVerifies([...self::ANA, 'document' => '0']);
        $this->signInAs($this->account)->verify();

        $this->signInAs($this->person('80999888'))->ask();
        $this->assertNull(IdentityAccessRequest::query()->sole()->proved_financiero_user_id);

        $this->travel(16)->minutes();
        $this->signInAs($this->account)->ask();
        $this->assertNull(IdentityAccessRequest::query()->whereBelongsTo($this->account, 'account')->sole()->proved_financiero_user_id);
    }

    public function test_a_request_alone_gives_no_access(): void
    {
        $this->financieroUser();
        $this->signInAs($this->account)->ask();

        $this->authorize()->assertRedirect(route('identity.entities.show', $this->entity));
        $this->assertNull(IdentityFinancieroUser::query()->sole()->identity_account_id);
    }

    private function ask(?string $message = null): TestResponse
    {
        return $this->post($this->issuer('entities/'.$this->entity->getKey().'/request'), ['message' => $message]);
    }
}
