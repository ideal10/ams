<?php

namespace Tests\Admin\Unit;

use App\Services\Identity\Jwt;
use App\Services\Identity\SigningKey;
use Tests\TestCase;

class IdentityJwtTest extends TestCase
{
    private static ?string $pem = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['identity.issuer.private_key' => self::$pem ??= SigningKey::generatePem()]);
    }

    public function test_a_signed_token_verifies_with_the_public_key(): void
    {
        $key = new SigningKey;
        $token = $key->sign(['sub' => '01ABC', 'name' => 'Ana Pérez']);

        $this->assertSame(['sub' => '01ABC', 'name' => 'Ana Pérez'], $key->verify($token));

        $header = json_decode((string) Jwt::base64UrlDecode(explode('.', $token)[0]), true);
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $key->jwk()['kid']], $header);
    }

    public function test_a_tampered_token_does_not_verify(): void
    {
        $key = new SigningKey;
        [$header, , $signature] = explode('.', $key->sign(['sub' => '01ABC']));
        $forged = $header.'.'.Jwt::base64UrlEncode('{"sub":"01XYZ"}').'.'.$signature;

        $this->assertNull($key->verify($forged));
        $this->assertNull($key->verify('not-a-token'));
    }

    public function test_a_token_signed_with_another_key_does_not_verify(): void
    {
        $other = openssl_pkey_get_private(SigningKey::generatePem());
        $token = Jwt::sign(['alg' => 'RS256', 'typ' => 'JWT'], ['sub' => '01ABC'], $other);

        $this->assertNull((new SigningKey)->verify($token));
    }

    public function test_the_jwk_is_the_public_half_with_a_stable_thumbprint(): void
    {
        $jwk = (new SigningKey)->jwk();

        $this->assertSame(['kty', 'use', 'alg', 'kid', 'n', 'e'], array_keys($jwk));
        $this->assertSame('AQAB', $jwk['e']);
        $this->assertSame($jwk['kid'], (new SigningKey)->jwk()['kid']);
    }

    public function test_base64url_round_trips_binary_data(): void
    {
        $bytes = random_bytes(33);

        $this->assertSame($bytes, Jwt::base64UrlDecode(Jwt::base64UrlEncode($bytes)));
        $this->assertDoesNotMatchRegularExpression('/[+\/=]/', Jwt::base64UrlEncode($bytes));
    }
}
