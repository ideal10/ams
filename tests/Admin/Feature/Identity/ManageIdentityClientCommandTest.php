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

        $this->artisan('identity:client', ['entity' => ['cubarral']])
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

        $this->artisan('identity:client', ['entity' => ['cubarral'], '--product' => 'office'])
            ->expectsOutputToContain('Give --redirect-uri')
            ->assertFailed();

        $this->artisan('identity:client', [
            'entity' => ['cubarral'],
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
        $this->artisan('identity:client', ['entity' => ['cubarral']])->assertSuccessful();
        $secret = OAuthClient::query()->sole()->secret;

        $this->artisan('identity:client', ['entity' => ['cubarral']])
            ->doesntExpectOutputToContain('IDENTITY_CLIENT_SECRET=')
            ->assertSuccessful();
        $this->assertSame($secret, OAuthClient::query()->sole()->secret);

        $this->artisan('identity:client', ['entity' => ['cubarral'], '--rotate-secret' => true])
            ->expectsOutputToContain('IDENTITY_CLIENT_SECRET=')
            ->assertSuccessful();
        $this->assertNotSame($secret, OAuthClient::query()->sole()->secret);
        $this->assertSame(1, OAuthClient::query()->count());
        $this->assertTrue(OAuthClient::query()->sole()->secretMatches(OAuthClient::query()->sole()->service_secret));
    }

    public function test_it_revokes_a_client(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        $this->artisan('identity:client', ['entity' => ['cubarral']])->assertSuccessful();

        $this->artisan('identity:client', ['entity' => ['cubarral'], '--revoke' => true])->assertSuccessful();

        $this->assertNotNull(OAuthClient::query()->sole()->revoked_at);
    }

    public function test_an_entity_without_a_subdomain_needs_explicit_redirect_uris(): void
    {
        $entity = Entity::factory()->create(['subdomain' => null]);

        $this->artisan('identity:client', ['entity' => [$entity->getKey()]])->assertFailed();

        $this->artisan('identity:client', ['entity' => [$entity->getKey()], '--redirect-uri' => ['https://x.test/identity/callback']])
            ->assertSuccessful();
    }

    public function test_an_unknown_entity_fails(): void
    {
        $this->artisan('identity:client', ['entity' => ['nope']])->assertFailed();
    }

    public function test_running_it_again_keeps_the_addresses_of_an_installation_in_a_folder(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        $uris = ['redirect_uris' => ['https://ideal-10.com/entidades/cubarral/identity/callback'], 'post_logout_redirect_uris' => ['https://ideal-10.com/entidades/cubarral/auth/login']];
        $this->artisan('identity:client', ['entity' => ['cubarral'], '--redirect-uri' => $uris['redirect_uris'], '--post-logout-uri' => $uris['post_logout_redirect_uris']])->assertSuccessful();

        $this->artisan('identity:client', ['entity' => ['cubarral']])->assertSuccessful();
        $this->artisan('identity:client', ['entity' => ['cubarral'], '--rotate-secret' => true])->assertSuccessful();

        $this->assertSame($uris, OAuthClient::query()->sole()->only(['redirect_uris', 'post_logout_redirect_uris']));

        $this->artisan('identity:client', ['entity' => ['cubarral'], '--redirect-uri' => ['https://x.test/identity/callback']])->assertSuccessful();
        $this->assertSame(['https://x.test/identity/callback'], OAuthClient::query()->sole()->redirect_uris);
        $this->assertSame($uris['post_logout_redirect_uris'], OAuthClient::query()->sole()->post_logout_redirect_uris);
    }

    public function test_a_revoked_client_stays_revoked_until_its_secret_is_rotated(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        $this->artisan('identity:client', ['entity' => ['cubarral']]);
        $this->artisan('identity:client', ['entity' => ['cubarral'], '--revoke' => true]);

        $this->artisan('identity:client', ['entity' => ['cubarral']])->expectsOutputToContain('stays so')->assertSuccessful();
        $this->assertNotNull(OAuthClient::query()->sole()->revoked_at);

        $this->artisan('identity:client', ['entity' => ['cubarral'], '--rotate-secret' => true])->expectsOutputToContain('IDENTITY_CLIENT_SECRET=')->assertSuccessful();
        $this->assertNull(OAuthClient::query()->sole()->revoked_at);
    }

    public function test_several_entities_are_registered_and_one_unknown_does_not_stop_the_rest(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        Entity::factory()->create(['subdomain' => 'acme']);

        $this->artisan('identity:client', ['entity' => ['cubarral', 'nope', 'acme']])
            ->expectsOutputToContain('No entity matches [nope].')
            ->expectsOutputToContain('php identity-configure --tenant=acme ')
            ->assertFailed();

        $this->assertSame(2, OAuthClient::query()->count());
    }

    public function test_the_options_of_one_entity_are_refused_with_several(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        Entity::factory()->create(['subdomain' => 'acme']);

        foreach ([['--redirect-uri' => ['https://x.test/c']], ['--post-logout-uri' => ['https://x.test/l']], ['--revoke' => true], ['--rotate-secret' => true]] as $option) {
            $this->artisan('identity:client', ['entity' => ['cubarral', 'acme'], ...$option])->expectsOutputToContain('Give one entity with')->assertFailed();
        }

        $this->assertSame(0, OAuthClient::query()->count());
    }

    public function test_the_line_for_financiero_does_not_carry_the_secret(): void
    {
        $entity = Entity::factory()->create(['subdomain' => 'cubarral']);

        $this->artisan('identity:client', ['entity' => ['cubarral']])
            ->expectsOutputToContain('--client-secret=- --redirect-uri=https://cubarral.financiero.ideal-10.com/identity/callback --entity-id='.$entity->getKey())
            ->assertSuccessful();
    }
}
