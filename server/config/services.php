<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'oidc' => [
        'enabled' => (bool) env('MONITOR_OIDC_ENABLED', filled(env('MONITOR_OIDC_ISSUER')) && filled(env('MONITOR_OIDC_CLIENT_ID'))),
        'issuer' => rtrim((string) env('MONITOR_OIDC_ISSUER', ''), '/'),
        'client_id' => (string) env('MONITOR_OIDC_CLIENT_ID', ''),
        'client_secret' => (string) env('MONITOR_OIDC_CLIENT_SECRET', ''),
        'label' => (string) env('MONITOR_OIDC_LABEL', 'OpenID Connect'),
        'password_url' => env('MONITOR_OIDC_PASSWORD_URL'),
        'scopes' => array_values(array_filter(explode(' ', (string) env('MONITOR_OIDC_SCOPES', 'openid email profile')))),
    ],

];
