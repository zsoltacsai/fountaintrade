<?php

declare(strict_types=1);

return [
    'cache_store' => null,
    'cache_ttl' => 300,
    'cache_prefix' => 'core:features:',
    'platform_defaults' => [
        'cash-management.sessions',
        'core.default-country',
        'core.onboarding',
        'pos.customer-search',
    ],
];
