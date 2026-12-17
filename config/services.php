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
        'base_url' => env('RESEND_BASE_URL', 'https://api.resend.com'),
        'timeout' => (int) env('RESEND_TIMEOUT', 10),
        'connect_timeout' => (int) env('RESEND_CONNECT_TIMEOUT', 5),
        'webhook_secret' => env('RESEND_WEBHOOK_SECRET'),
        'webhook_tolerance' => 300,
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

    'nav' => [
        'base_url' => env('NAV_BASE_URL', 'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3'),
        'login' => env('NAV_LOGIN'),
        'password' => env('NAV_PASSWORD'),
        'signing_key' => env('NAV_SIGNING_KEY'),
        'tax_number' => env('NAV_TAX_NUMBER'),
        'timeout' => (int) env('NAV_TIMEOUT', 5),
        'software' => [
            'id' => env('NAV_SOFTWARE_ID', \FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier::PLACEHOLDER),
            'name' => env('NAV_SOFTWARE_NAME', 'Vendolum'),
            'operation' => env('NAV_SOFTWARE_OPERATION', 'ONLINE_SERVICE'),
            'main_version' => env('NAV_SOFTWARE_MAIN_VERSION', '2.0'),
            'dev_name' => env('NAV_SOFTWARE_DEV_NAME', 'Fountainbridge'),
            'dev_contact' => env('NAV_SOFTWARE_DEV_CONTACT', 'contact@vendolum.com'),
        ],
    ],

];
