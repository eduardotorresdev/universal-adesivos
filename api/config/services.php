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

    /*
    | Provedores de identidade do login social (ADR 0005). O ID token é verificado
    | contra o JWKS do provedor; `client_ids` são os `aud` aceitos. No Google o app
    | usa o client **Web** como `webClientId` nas duas plataformas, então o `aud` é
    | sempre o client Web. Client ids são públicos (vão no app), por isso o default.
    */
    'login_social' => [
        'google' => [
            'jwks_url' => 'https://www.googleapis.com/oauth2/v3/certs',
            'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
            'client_ids' => array_filter(explode(',', (string) env('GOOGLE_CLIENT_IDS', '985900862530-p76ln9uvrdecnkljk26ma8tdm5ifsh1n.apps.googleusercontent.com'))),
        ],
    ],

];
