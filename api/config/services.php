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

    // lotwise Python AI service (gatekeeper -> DB filter -> ranking).
    'ai' => [
        'url' => env('AI_SERVICE_URL', 'http://ai:8001'),
    ],

    // Auction data API. NOTE: auctionsapi.com is a third-party reseller, NOT an
    // authorized Copart/IAAI partner — DEV/EVAL only until an authorized feed is
    // secured (see Documentation/02-data-sourcing.md, D-003/D-016).
    'auctionsapi' => [
        'url' => env('AUCTIONSAPI_URL', 'https://auctionsapi.com/api'),
        'key' => env('AUCTIONSAPI_TOKEN'),
    ],

    // Shared secret for internal service-to-service calls (AI -> Laravel top-up).
    'internal' => [
        'token' => env('INTERNAL_API_TOKEN'),
    ],

];
