<?php

namespace App\Services\Identity;

/**
 * Where the OpenID Connect issuer is served and whether it is (config/identity.php).
 *
 * The issuer lands dark: it is on only when IDENTITY_ISSUER_ENABLED is true
 * and IDENTITY_ISSUER_URL names an absolute URL.
 */
class IssuerSettings
{
    public static function enabled(): bool
    {
        return (bool) config('identity.issuer.enabled') && self::host() !== null;
    }

    /**
     * The issuer identifier (`iss`), without a trailing slash.
     */
    public static function url(): string
    {
        return rtrim((string) config('identity.issuer.url'), '/');
    }

    /**
     * The host the issuer routes are bound to, or null without a valid URL.
     */
    public static function host(): ?string
    {
        $host = parse_url((string) config('identity.issuer.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    /**
     * The URL path the issuer routes hang from ('' for the host's root).
     */
    public static function pathPrefix(): string
    {
        return trim((string) parse_url((string) config('identity.issuer.url'), PHP_URL_PATH), '/');
    }

    public static function endpoint(string $path): string
    {
        return self::url().'/'.ltrim($path, '/');
    }

    /**
     * @return list<string>
     */
    public static function supportedScopes(): array
    {
        return array_values(config('identity.issuer.scopes', ['openid']));
    }
}
