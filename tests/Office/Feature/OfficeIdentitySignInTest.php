<?php

namespace Tests\Office\Feature;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityMembership;
use App\Models\OAuthClient;
use App\Office\Http\Controllers\Auth\IdentitySignInController;
use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\Admin\Concerns\BootsWithTheIdentityIssuer;
use Tests\TenantTestCase;

/**
 * Office signing in through IDEAL.10 (plan phase 2): on while the entity has
 * an Office client on the issuer, with no username and password fallback.
 */
class OfficeIdentitySignInTest extends TenantTestCase
{
    use BootsWithTheIdentityIssuer {
        setUp as bootWithTheIdentityIssuer;
    }

    private Entity $entity;

    private OfficeUser $officeUser;

    private IdentityAccount $account;

    protected function setUp(): void
    {
        $this->bootWithTheIdentityIssuer();
        $this->withoutVite();

        $this->entity = $this->tenant->entityRecord()->sole();
        $this->officeUser = OfficeUser::factory()->create(['username' => 'ana', 'password' => 'office-password']);
        $this->account = IdentityAccount::factory()->create(['email' => 'ana@acme.test']);
        IdentityMembership::factory()->create([
            'identity_account_id' => $this->account->getKey(),
            'entity_id' => $this->entity->getKey(),
            'office_user_id' => $this->officeUser->getKey(),
        ]);
    }

    public function test_without_an_office_client_the_password_form_still_works(): void
    {
        $this->get(route('office.login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/Login'));

        $this->post(route('office.login.store'), ['username' => 'ana', 'password' => 'office-password'])
            ->assertRedirect(route('office.root'));

        $this->assertAuthenticatedAs($this->officeUser, 'office');
        $this->get(route('office.sso.redirect'))->assertNotFound();
    }

    public function test_a_revoked_office_client_keeps_the_password_form(): void
    {
        $this->officeClient()->forceFill(['revoked_at' => now()])->save();

        $this->get(route('office.login'))->assertInertia(fn ($page) => $page->component('auth/Login'));
    }

    public function test_with_an_office_client_the_page_only_offers_ideal10(): void
    {
        $this->officeClient();

        $this->get(route('office.login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/IdentitySignIn')
                ->where('signInUrl', route('office.sso.redirect')));
    }

    public function test_with_an_office_client_passwords_are_refused(): void
    {
        $this->officeClient();

        $this->post(route('office.login.store'), ['username' => 'ana', 'password' => 'office-password'])
            ->assertRedirect(route('office.login'))
            ->assertSessionHas('office.error');

        $this->assertGuest('office');
    }

    public function test_signing_in_through_ideal10_logs_in_the_linked_office_user(): void
    {
        $client = $this->officeClient();

        $callback = $this->signInAtTheIssuer($this->startSignIn($client));

        $callback->assertRedirect(route('office.root'));
        $this->assertAuthenticatedAs($this->officeUser, 'office');
    }

    public function test_a_callback_with_another_state_is_rejected(): void
    {
        $client = $this->officeClient();
        $authorizeUrl = $this->startSignIn($client);

        $location = $this->authorizeAtTheIssuer($authorizeUrl);
        $tampered = preg_replace('/state=[^&]+/', 'state=forged', $location);

        $this->get($tampered)
            ->assertRedirect(route('office.login'))
            ->assertSessionHas('office.error');

        $this->assertGuest('office');
    }

    public function test_a_callback_without_a_pending_sign_in_is_rejected(): void
    {
        $this->officeClient();

        $this->get(route('office.sso.callback', ['code' => 'anything', 'state' => 'anything']))
            ->assertRedirect(route('office.login'))
            ->assertSessionHas('office.error');

        $this->assertGuest('office');
    }

    public function test_an_account_without_a_membership_is_rejected(): void
    {
        $client = $this->officeClient();
        IdentityMembership::query()->delete();

        $this->signInAtTheIssuer($this->startSignIn($client))
            ->assertRedirect(route('office.login'))
            ->assertSessionHas('office.error');

        $this->assertGuest('office');
    }

    public function test_a_membership_without_an_office_user_is_rejected(): void
    {
        $client = $this->officeClient();
        IdentityMembership::query()->update(['office_user_id' => null]);

        $this->signInAtTheIssuer($this->startSignIn($client))
            ->assertRedirect(route('office.login'))
            ->assertSessionHas('office.error', 'Su cuenta IDEAL.10 no está vinculada a un usuario de la oficina de esta entidad.');

        $this->assertGuest('office');
    }

    public function test_a_code_is_only_redeemed_once(): void
    {
        $client = $this->officeClient();
        $location = $this->authorizeAtTheIssuer($this->startSignIn($client));
        $pending = session(IdentitySignInController::SESSION_KEY);

        $this->get($location)->assertRedirect(route('office.root'));
        Auth::guard('office')->logout();

        $this->withSession([IdentitySignInController::SESSION_KEY => $pending])
            ->get($location)
            ->assertRedirect(route('office.login'));

        $this->assertGuest('office');
    }

    public function test_logging_out_also_ends_the_issuer_session(): void
    {
        $client = $this->officeClient();

        $response = $this->actingAs($this->officeUser, 'office')->post(route('office.logout'));

        $this->assertGuest('office');
        $this->assertStringStartsWith(static::issuerUrl().'/oauth/logout?client_id='.$client->getKey(), (string) $response->headers->get('Location'));
    }

    private function officeClient(): OAuthClient
    {
        return OAuthClient::factory()->create([
            'entity_id' => $this->entity->getKey(),
            'product' => OAuthClient::PRODUCT_OFFICE,
            'redirect_uris' => [route('office.sso.callback')],
            'post_logout_redirect_uris' => [route('office.login')],
        ]);
    }

    /**
     * "Ingresar con IDEAL.10": the authorization request Office sends.
     */
    private function startSignIn(OAuthClient $client): string
    {
        $location = (string) $this->get(route('office.sso.redirect'))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith(static::issuerUrl().'/oauth/authorize?', $location);
        $this->assertSame($client->getKey(), $query['client_id']);
        $this->assertSame(route('office.sso.callback'), $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotEmpty($query['state']);
        $this->assertNotEmpty($query['nonce']);

        return $location;
    }

    /**
     * The issuer, with the account signed in, answers with a redirect to the callback.
     */
    private function authorizeAtTheIssuer(string $authorizeUrl): string
    {
        $this->actingAs($this->account, 'identity');
        $location = (string) $this->get($authorizeUrl)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(route('office.sso.callback').'?', $location);

        return $location;
    }

    private function signInAtTheIssuer(string $authorizeUrl): TestResponse
    {
        return $this->get($this->authorizeAtTheIssuer($authorizeUrl));
    }
}
