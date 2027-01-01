<?php

namespace Tests\Admin\Feature\Identity;

use App\Notifications\IdentityResetPassword;
use App\Services\Identity\SigningKey;
use Illuminate\Support\Facades\Notification;

/**
 * As in production: the issuer on a path (`ideal-10.com/accounts`) of the
 * host that also serves the Site and Admin. phpunit.xml serves those two on
 * localhost.
 */
class IdentityIssuerOnAPathTest extends IdentityIssuerTestCase
{
    private const HOST = 'http://localhost';

    protected static function issuerUrl(): string
    {
        return self::HOST.'/accounts';
    }

    public function test_discovery_names_every_endpoint_under_the_path(): void
    {
        $document = $this->get($this->issuer('.well-known/openid-configuration'))->assertOk()->json();

        $this->assertSame(self::issuerUrl(), $document['issuer']);
        foreach (['authorization', 'token', 'userinfo', 'end_session'] as $endpoint) {
            $this->assertStringStartsWith(self::issuerUrl().'/oauth/', $document["{$endpoint}_endpoint"]);
        }
        $this->get($document['jwks_uri'])->assertOk()->assertJsonCount(1, 'keys');
    }

    public function test_a_person_signs_in_and_out_under_the_path(): void
    {
        $this->account->update(['document_number' => '52123456', 'password_changed_at' => now()->subDay()]);
        $this->authorize()->assertRedirect($this->issuer('login'));
        $this->get($this->issuer('login'))->assertOk()->assertSee('action="'.$this->issuer('login').'"', false);

        $intended = $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'password'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($this->issuer('oauth/authorize'), $intended);

        $query = $this->redirectQuery($this->get($intended));
        $this->assertSame(self::issuerUrl(), $query['iss']);
        $tokens = $this->exchange($query['code'])->assertOk()->json();
        $this->assertSame(self::issuerUrl(), (new SigningKey)->verify($tokens['id_token'])['iss']);
        $this->withToken($tokens['access_token'])->get($this->issuer('oauth/userinfo'))->assertOk();

        $this->get(self::issuerUrl())->assertOk()->assertSee('Sus entidades');
        $this->get($this->issuer('oauth/logout').'?'.http_build_query(['client_id' => $this->client->getKey()]))->assertOk();
        $this->assertGuest('identity');
    }

    public function test_the_mailed_link_opens_under_the_path(): void
    {
        Notification::fake();

        $this->post($this->issuer('password/forgot'), ['email' => 'ana@acme.test'])->assertRedirect($this->issuer('password/sent'));

        $notification = Notification::sent($this->account, IdentityResetPassword::class)->sole();
        $url = $notification->toMail($this->account)->url;
        $this->assertStringStartsWith($this->issuer('password/reset/'), $url);
        $this->get($url)->assertOk();
    }

    public function test_the_site_and_admin_still_answer_beside_it(): void
    {
        $this->assertSame('site.home', app('router')->getRoutes()->match(request()->create(self::HOST.'/'))->getName());
        $this->get(self::HOST.'/')->assertOk();
        $this->get(self::HOST.'/admin/login')->assertOk();
        $this->get(self::HOST.'/accounts-of-nobody')->assertNotFound();
        $this->get(self::HOST.'/.well-known/openid-configuration')->assertNotFound();
        $this->get(self::HOST.'/login')->assertNotFound();
    }
}
