<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'wompi' => [
        'endpoint' => env('WOMPI_ENDPOINT'),
        'endpoint_local' => env('WOMPI_ENDPOINT_LOCAL'),
    ],

    'ecollect' => [
        'endpoint' => env('ECOLLECT_ENDPOINT'),
        'endpoint_local' => env('ECOLLECT_ENDPOINT_LOCAL'),
    ],

    'nuvei' => [
        'endpoint' => env('NUVEI_ENDPOINT'),
        'endpoint_local' => env('NUVEI_ENDPOINT_LOCAL'),
    ],

    'financiero' => [
        'scheme' => env('FINANCIERO_APP_SCHEME', 'http'),
        'host' => env('FINANCIERO_APP_HOST', 'localhost'),
        'port' => env('FINANCIERO_APP_PORT', 8000),
    ],
];
