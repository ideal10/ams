<?php

namespace Tests\Admin\Unit;

use App\Services\Identity\IssuerSettings;
use Tests\TestCase;

class IdentityIssuerSettingsTest extends TestCase
{
    public function test_a_host_url_serves_the_issuer_from_its_root(): void
    {
        config(['identity.issuer.enabled' => true, 'identity.issuer.url' => 'https://accounts.ideal-10.com/']);

        $this->assertTrue(IssuerSettings::enabled());
        $this->assertSame('https://accounts.ideal-10.com', IssuerSettings::url());
        $this->assertSame('accounts.ideal-10.com', IssuerSettings::host());
        $this->assertSame('', IssuerSettings::pathPrefix());
        $this->assertSame('https://accounts.ideal-10.com/oauth/token', IssuerSettings::endpoint('oauth/token'));
    }

    public function test_a_url_with_a_path_serves_the_issuer_under_it(): void
    {
        config(['identity.issuer.enabled' => true, 'identity.issuer.url' => 'https://ideal-10.com/accounts']);

        $this->assertSame('ideal-10.com', IssuerSettings::host());
        $this->assertSame('accounts', IssuerSettings::pathPrefix());
        $this->assertSame('https://ideal-10.com/accounts/oauth/jwks', IssuerSettings::endpoint('/oauth/jwks'));
    }

    public function test_it_stays_off_unless_enabled_with_a_valid_url(): void
    {
        config(['identity.issuer.enabled' => false, 'identity.issuer.url' => 'https://accounts.ideal-10.com']);
        $this->assertFalse(IssuerSettings::enabled());

        config(['identity.issuer.enabled' => true, 'identity.issuer.url' => 'not a url']);
        $this->assertFalse(IssuerSettings::enabled());
    }
}
