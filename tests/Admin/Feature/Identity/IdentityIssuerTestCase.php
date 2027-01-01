<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\IdentityMembership;
use App\Models\OAuthClient;
use App\Services\Identity\Jwt;
use Database\Factories\OAuthClientFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Admin\Concerns\BootsWithTheIdentityIssuer;
use Tests\TestCase;

/**
 * An enabled issuer at http://accounts.test with one entity, its Financiero
 * client and an account with a user in it (and a membership, for Office),
 * plus helpers for the code flow.
 */
abstract class IdentityIssuerTestCase extends TestCase
{
    use BootsWithTheIdentityIssuer {
        setUp as bootWithTheIdentityIssuer;
    }
    use RefreshDatabase;

    protected const REDIRECT_URI = 'https://acme.financiero.test/identity/callback';

    protected const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk-longer-than-43';

    protected Entity $entity;

    protected OAuthClient $client;

    protected IdentityAccount $account;

    protected IdentityFinancieroUser $link;

    protected function setUp(): void
    {
        $this->bootWithTheIdentityIssuer();
        // The pages load resources/css/identity.css; no build is needed here.
        // Tenancy's ViteBundler rebinds Vite the first time tenancy is
        // resolved, which would drop the fake, so resolve it first.
        tenancy();
        $this->withoutVite();

        $this->entity = Entity::factory()->create(['slug' => 'acme', 'subdomain' => 'acme', 'name' => 'Alcaldía de Acme']);
        $this->client = OAuthClient::factory()->create(['entity_id' => $this->entity->getKey(), 'redirect_uris' => [self::REDIRECT_URI]]);
        $this->account = IdentityAccount::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@acme.test']);
        IdentityMembership::factory()->create([
            'identity_account_id' => $this->account->getKey(),
            'entity_id' => $this->entity->getKey(),
            'office_user_id' => '01JFAKEOFFICEUSER000000000',
            'roles' => ['Tesorero'],
        ]);
        $this->link = IdentityFinancieroUser::factory()->linkedTo($this->account)->create([
            'entity_id' => $this->entity->getKey(),
            'financiero_user_id' => 7,
            'document' => '52.123.456',
            'username' => 'APEREZ',
        ]);
    }

    protected function issuer(string $path): string
    {
        return static::issuerUrl().'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    protected function authorizeParameters(array $overrides = []): array
    {
        return array_merge([
            'response_type' => 'code',
            'client_id' => $this->client->getKey(),
            'redirect_uri' => self::REDIRECT_URI,
            'scope' => 'openid profile email entity',
            'state' => 'state-123',
            'nonce' => 'nonce-456',
            'code_challenge' => Jwt::base64UrlEncode(hash('sha256', self::VERIFIER, true)),
            'code_challenge_method' => 'S256',
        ], $overrides);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    protected function authorize(array $overrides = []): TestResponse
    {
        return $this->get($this->issuer('oauth/authorize').'?'.http_build_query($this->authorizeParameters($overrides)));
    }

    /**
     * Query parameters of the redirect back to the client.
     *
     * @return array<string, string>
     */
    protected function redirectQuery(TestResponse $response): array
    {
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT_URI.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    protected function codeForSignedInAccount(): string
    {
        $this->actingAs($this->account, 'identity');

        return $this->redirectQuery($this->authorize()->assertRedirect())['code'];
    }

    /**
     * @param  array<string, string>  $overrides
     */
    protected function exchange(string $code, array $overrides = []): TestResponse
    {
        return $this->post($this->issuer('oauth/token'), array_merge([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::REDIRECT_URI,
            'code_verifier' => self::VERIFIER,
            'client_id' => $this->client->getKey(),
            'client_secret' => OAuthClientFactory::SECRET,
        ], $overrides));
    }
}
