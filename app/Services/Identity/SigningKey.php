<?php

namespace App\Services\Identity;

use RuntimeException;

/**
 * The issuer's RSA key pair: signs ID tokens and is published as a JWK.
 * Read from IDENTITY_ISSUER_PRIVATE_KEY, or from the file at
 * `identity.issuer.private_key_path` (`php artisan identity:keys`).
 */
class SigningKey
{
    private ?\OpenSSLAsymmetricKey $privateKey = null;

    public function privateKey(): \OpenSSLAsymmetricKey
    {
        if ($this->privateKey !== null) {
            return $this->privateKey;
        }

        $pem = config('identity.issuer.private_key');

        if (blank($pem)) {
            $path = (string) config('identity.issuer.private_key_path');

            if ($path === '' || ! is_file($path)) {
                throw new RuntimeException('The identity issuer has no signing key: set IDENTITY_ISSUER_PRIVATE_KEY or run `php artisan identity:keys`.');
            }

            $pem = (string) file_get_contents($path);
        }

        // Keys pasted into a one-line .env value keep their line breaks as "\n".
        $key = openssl_pkey_get_private(str_replace('\n', "\n", (string) $pem));

        if ($key === false || (openssl_pkey_get_details($key)['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new RuntimeException('The identity issuer signing key is not a readable RSA private key.');
        }

        return $this->privateKey = $key;
    }

    public function publicKey(): \OpenSSLAsymmetricKey
    {
        $details = openssl_pkey_get_details($this->privateKey());

        return openssl_pkey_get_public($details['key']);
    }

    /**
     * The public key as a JWK, with its RFC 7638 thumbprint as `kid`.
     *
     * @return array{kty: string, use: string, alg: string, kid: string, n: string, e: string}
     */
    public function jwk(): array
    {
        $rsa = openssl_pkey_get_details($this->privateKey())['rsa'];
        $n = Jwt::base64UrlEncode($rsa['n']);
        $e = Jwt::base64UrlEncode($rsa['e']);

        return [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $this->keyId($n, $e),
            'n' => $n,
            'e' => $e,
        ];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function sign(array $claims): string
    {
        return Jwt::sign(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $this->jwk()['kid']], $claims, $this->privateKey());
    }

    /**
     * Claims of a token this issuer signed, or null.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $token): ?array
    {
        return Jwt::verify($token, $this->publicKey());
    }

    /**
     * A new 2048-bit RSA private key as PEM.
     */
    public static function generatePem(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        if ($key === false) {
            throw new RuntimeException('OpenSSL could not generate an RSA key.');
        }

        openssl_pkey_export($key, $pem);

        return $pem;
    }

    private function keyId(string $n, string $e): string
    {
        return Jwt::base64UrlEncode(hash('sha256', '{"e":"'.$e.'","kty":"RSA","n":"'.$n.'"}', true));
    }
}
