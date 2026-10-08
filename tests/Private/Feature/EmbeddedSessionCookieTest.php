<?php

namespace Tests\Private\Feature;

use Tests\TenantTestCase;

/**
 * Financiero embeds AMS in an iframe from another site, which only keeps the
 * session cookie when it is SameSite=None; Secure; Partitioned.
 */
class EmbeddedSessionCookieTest extends TenantTestCase
{
    private function sessionCookieHeader(): string
    {
        $response = $this->get(route('private.login', absolute: false))->assertOk();

        return collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'))
            ->__toString();
    }

    public function test_session_cookie_is_not_opened_to_third_parties_by_default(): void
    {
        $header = strtolower($this->sessionCookieHeader());

        $this->assertStringNotContainsString('samesite=none', $header);
        $this->assertStringNotContainsString('partitioned', $header);
    }

    public function test_session_cookie_can_be_made_third_party_safe_from_the_environment(): void
    {
        config(['session.same_site' => 'none', 'session.secure' => true, 'session.partitioned' => true]);

        $header = strtolower($this->sessionCookieHeader());

        $this->assertStringContainsString('samesite=none', $header);
        $this->assertStringContainsString('secure', $header);
        $this->assertStringContainsString('partitioned', $header);
    }
}
