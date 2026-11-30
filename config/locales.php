<?php

declare(strict_types=1);

return [
    'default' => env('APP_LOCALE', 'en'),
    'fallback' => env('APP_FALLBACK_LOCALE', 'en'),
    'supported' => [
        'en' => [
            'code' => 'en',
            'name' => 'English',
            'native_name' => 'English',
            'intl' => 'en-US',
            'direction' => 'ltr',
            'currency' => 'EUR',
            'date_format' => 'MMM d, y',
            'number_format' => [
                'decimal_separator' => '.',
                'thousands_separator' => ',',
            ],
        ],
        'hu' => [
            'code' => 'hu',
            'name' => 'Hungarian',
            'native_name' => 'Magyar',
            'intl' => 'hu-HU',
            'direction' => 'ltr',
            'currency' => 'HUF',
            'date_format' => 'y. MMM d.',
            'number_format' => [
                'decimal_separator' => ',',
                'thousands_separator' => "\u{00A0}",
            ],
        ],
    ],
];
