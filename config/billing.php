<?php

declare(strict_types=1);

return [
    'identity_key' => env('BILLING_IDENTITY_KEY'),
    'mode' => env('BILLING_MODE', 'test'),
    'payment_provider' => env('BILLING_PAYMENT_PROVIDER', 'fake'),
    'webhook_secrets' => array_values(array_filter(array_map('trim', explode(',', (string) env('BILLING_WEBHOOK_SECRETS', ''))))),
];
