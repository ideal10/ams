<?php

/*
 * The central OpenID Connect issuer: AMS signs staff in once for Financiero
 * and the other IDEAL.10 products (docs/plans/ideal10-oauth-sso.md).
 *
 * It lands dark: with IDENTITY_ISSUER_ENABLED unset or false no issuer route
 * is registered, so `/.well-known/openid-configuration`, `/oauth/*` and the
 * issuer's sign-in page answer 404 and AMS behaves as before.
 */

return [

    'issuer' => [

        'enabled' => (bool) env('IDENTITY_ISSUER_ENABLED', false),

        /*
         * The issuer identifier (`iss`), also where its routes are served:
         * the URL's host is the route domain and its path, if any, the
         * prefix. Add the host to APP_CENTRAL_DOMAINS so tenancy leaves it
         * alone. Without a value the issuer stays off even when enabled.
         */
        'url' => env('IDENTITY_ISSUER_URL'),

        /*
         * RSA private key (PEM) that signs ID tokens: the key itself in
         * IDENTITY_ISSUER_PRIVATE_KEY, or a file at `private_key_path`
         * (`php artisan identity:keys` writes one).
         */
        'private_key' => env('IDENTITY_ISSUER_PRIVATE_KEY'),

        'private_key_path' => env('IDENTITY_ISSUER_PRIVATE_KEY_PATH', storage_path('app/private/identity/issuer-private.pem')),

        /** Seconds an authorization code may wait for its token request. */
        'code_ttl' => (int) env('IDENTITY_CODE_TTL', 60),

        /** Seconds an access token (and the ID token issued with it) lives. */
        'token_ttl' => (int) env('IDENTITY_TOKEN_TTL', 3600),

        /** Scopes a client may ask for. `openid` is required. */
        'scopes' => ['openid', 'profile', 'email', 'entity'],
    ],

    /*
     * ID numbers that may be registered in a day from one IP. Each number
     * shows where its owner works, so this slows down looking up many; a
     * whole town hall registers through one address, so it stays high.
     */
    'numbers_per_ip_per_day' => (int) env('IDENTITY_NUMBERS_PER_IP_PER_DAY', 300),

];
