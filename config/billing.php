<?php

declare(strict_types=1);

return [
    'identity_key' => env('BILLING_IDENTITY_KEY'),
    'mode' => env('BILLING_MODE', 'test'),
    'payment_provider' => env('BILLING_PAYMENT_PROVIDER', 'fake'),
    'platform_vat_status' => env('BILLING_PLATFORM_VAT_STATUS', 'aam'),
    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'api_version' => env('STRIPE_API_VERSION'),
        'pinned_api_version' => '2025-09-30.clover',
        'product_id' => env('STRIPE_PRODUCT_ID'),
    ],
    'webhook_secrets' => array_values(array_filter(array_map('trim', explode(',', (string) env('BILLING_WEBHOOK_SECRETS', ''))))),
];
