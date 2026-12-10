<?php

declare(strict_types=1);

return [
    'identity_key' => env('BILLING_IDENTITY_KEY'),
    'mode' => env('BILLING_MODE', 'test'),
    'payment_provider' => env('BILLING_PAYMENT_PROVIDER', 'fake'),
    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'api_version' => env('STRIPE_API_VERSION'),
        'product_id' => env('STRIPE_PRODUCT_ID'),
    ],
    'webhook_secrets' => array_values(array_filter(array_map('trim', explode(',', (string) env('BILLING_WEBHOOK_SECRETS', ''))))),
];
