<?php

namespace App\Services\Identity;

use JsonException;

/**
 * The few JSON Web Token pieces the issuer needs (RS256 compact
 * serialization), built on ext-openssl so no package is added.
 */
class Jwt
{
    public static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $value): string|false
    {
        $padded = strtr($value, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);

        return base64_decode($padded, true);
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $claims
     *
     * @throws JsonException
     */
    public static function sign(array $header, array $claims, \OpenSSLAsymmetricKey $privateKey): string
    {
        $signingInput = self::base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))
            .'.'.self::base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        return $signingInput.'.'.self::base64UrlEncode($signature);
    }

    /**
     * The claims of an RS256 token whose signature the public key verifies,
     * or null when the token is malformed or the signature does not match.
     * Expiry and audience are left to the caller.
     *
     * @return array<string, mixed>|null
     */
    public static function verify(string $token, \OpenSSLAsymmetricKey $publicKey): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedClaims, $encodedSignature] = $parts;

        $header = json_decode((string) self::base64UrlDecode($encodedHeader), true);
        $claims = json_decode((string) self::base64UrlDecode($encodedClaims), true);
        $signature = self::base64UrlDecode($encodedSignature);

        if (! is_array($header) || ($header['alg'] ?? null) !== 'RS256' || ! is_array($claims) || $signature === false) {
            return null;
        }

        $verified = openssl_verify($encodedHeader.'.'.$encodedClaims, $signature, $publicKey, OPENSSL_ALGO_SHA256);

        return $verified === 1 ? $claims : null;
    }
}
