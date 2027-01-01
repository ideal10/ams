<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\Entity;
use App\Models\OAuthClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageIdentityClientCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'identity.issuer.url' => 'https://accounts.ideal-10.com',
            'services.financiero' => ['scheme' => 'https', 'host' => 'financiero.ideal-10.com', 'port' => 443],
        ]);
    }

    public function test_it_registers_the_entitys_financiero_with_derived_redirect_uris(): void
    {
        $entity = Entity::factory()->create(['subdomain' => 'cubarral', 'slug' => 'cubarral']);

        $this->artisan('identity:client', ['entity' => 'cubarral'])
            ->expectsOutputToContain('IDENTITY_ISSUER=https://accounts.ideal-10.com')
            ->expectsOutputToContain('IDENTITY_CLIENT_SECRET=')
            ->expectsOutputToContain('IDENTITY_ENTITY_ID='.$entity->getKey())
            ->assertSuccessful();

        $client = OAuthClient::query()->sole();

        $this->assertSame($entity->getKey(), $client->entity_id);
        $this->assertSame('financiero', $client->product);
        $this->assertSame(['https://cubarral.financiero.ideal-10.com/identity/callback'], $client->redirect_uris);
        $this->assertSame(['https://cubarral.financiero.ideal-10.com/auth/login'], $client->post_logout_redirect_uris);
        $this->assertTrue($client->secretMatches($client->service_secret));
        $this->assertNotSame($client->service_secret, $client->getRawOriginal('service_secret'));
    }

    public function test_an_office_client_prints_no_secret_and_needs_an_office_url(): void
    {
        $entity = Entity::factory()->create(['subdomain' => 'cubarral', 'tenant_id' => null]);

        $this->artisan('identity:client', ['entity' => 'cubarral', '--product' => 'office'])
            ->expectsOutputToContain('Give --redirect-uri')
            ->assertFailed();

        $this->artisan('identity:client', [
            'entity' => 'cubarral',
            '--product' => 'office',
            '--redirect-uri' => ['https://cubarral.webams.co/office/sso/callback'],
            '--post-logout-uri' => ['https://cubarral.webams.co/office/login'],
        ])
            ->expectsOutputToContain('signs in through IDEAL.10 only')
            ->doesntExpectOutputToContain('IDENTITY_CLIENT_SECRET=')
            ->assertSuccessful();

        $client = OAuthClient::query()->sole();

        $this->assertSame($entity->getKey(), $client->entity_id);
        $this->assertSame(OAuthClient::PRODUCT_OFFICE, $client->product);
        $this->assertSame(['https://cubarral.webams.co/office/sso/callback'], $client->redirect_uris);
        $this->assertSame(['https://cubarral.webams.co/office/login'], $client->post_logout_redirect_uris);
    }

    public function test_running_it_again_keeps_the_secret_unless_rotated(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        $this->artisan('identity:client', ['entity' => 'cubarral'])->assertSuccessful();
        $secret = OAuthClient::query()->sole()->secret;

        $this->artisan('identity:client', ['entity' => 'cubarral'])
            ->doesntExpectOutputToContain('IDENTITY_CLIENT_SECRET=')
            ->assertSuccessful();
        $this->assertSame($secret, OAuthClient::query()->sole()->secret);

        $this->artisan('identity:client', ['entity' => 'cubarral', '--rotate-secret' => true])
            ->expectsOutputToContain('IDENTITY_CLIENT_SECRET=')
            ->assertSuccessful();
        $this->assertNotSame($secret, OAuthClient::query()->sole()->secret);
        $this->assertSame(1, OAuthClient::query()->count());
        $this->assertTrue(OAuthClient::query()->sole()->secretMatches(OAuthClient::query()->sole()->service_secret));
    }

    public function test_it_revokes_a_client(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        $this->artisan('identity:client', ['entity' => 'cubarral'])->assertSuccessful();

        $this->artisan('identity:client', ['entity' => 'cubarral', '--revoke' => true])->assertSuccessful();

        $this->assertNotNull(OAuthClient::query()->sole()->revoked_at);
    }

    public function test_an_entity_without_a_subdomain_needs_explicit_redirect_uris(): void
    {
        $entity = Entity::factory()->create(['subdomain' => null]);

        $this->artisan('identity:client', ['entity' => $entity->getKey()])->assertFailed();

        $this->artisan('identity:client', ['entity' => $entity->getKey(), '--redirect-uri' => ['https://x.test/identity/callback']])
            ->assertSuccessful();
    }

    public function test_an_unknown_entity_fails(): void
    {
        $this->artisan('identity:client', ['entity' => 'nope'])->assertFailed();
    }
}
