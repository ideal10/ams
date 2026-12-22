<?php

use App\Counter\Models\CounterUser;
use App\Models\AdminUser;
use App\Models\FinancieroServicePrincipal;
use App\Models\IdentityAccount;
use App\Office\Models\OfficeUser;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option controls the default authentication "guard" and password
    | reset options for your application. You may change these defaults
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => 'admin',
        'passwords' => 'admin_users',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | here which uses session storage and the Eloquent user provider.
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'admin' => [
            'driver' => 'session',
            'provider' => 'admin_users',
        ],

        'office' => [
            'driver' => 'session',
            'provider' => 'office_users',
        ],

        'counter' => [
            'driver' => 'session',
            'provider' => 'counter_users',
        ],

        // Central accounts signing in on the OpenID Connect issuer (config/identity.php).
        'identity' => [
            'driver' => 'session',
            'provider' => 'identity_accounts',
        ],

        'financiero_service' => [
            'driver' => 'financiero_sanctum',
            'provider' => 'financiero_service_principals',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | If you have multiple user tables or models you may configure multiple
    | sources which represent each model / table. These sources may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'admin_users' => [
            'driver' => 'eloquent',
            'model' => AdminUser::class,
        ],

        'office_users' => [
            'driver' => 'eloquent',
            'model' => OfficeUser::class,
        ],

        'counter_users' => [
            'driver' => 'eloquent',
            'model' => CounterUser::class,
        ],

        'identity_accounts' => [
            'driver' => 'eloquent',
            'model' => IdentityAccount::class,
        ],

        'financiero_service_principals' => [
            'driver' => 'eloquent',
            'model' => FinancieroServicePrincipal::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | You may specify multiple password reset configurations if you have more
    | than one user table or model in the application and you want to have
    | separate password reset settings based on the specific user types.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'admin_users' => [
            'provider' => 'admin_users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],

        'office_users' => [
            'provider' => 'office_users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],

        'counter_users' => [
            'provider' => 'counter_users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],

        // Central identity accounts (the OpenID Connect issuer), on their own
        // table: the Admin's is keyed by the same kind of email.
        'identity_accounts' => [
            'provider' => 'identity_accounts',
            'table' => 'identity_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the amount of seconds before a password confirmation
    | times out and the user is prompted to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => 10800,

];
