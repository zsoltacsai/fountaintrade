<?php

declare(strict_types=1);

return [
    'trial_days' => 14,
    'trial_plan' => 'business',
    'grace_days' => 7,
    'claim_retention_months' => 24,
    'paid_countries' => ['HU'],
    'checkout_ttl_hours' => 24,
    'lock_wait_seconds' => 5,
    'webhook_max_bytes' => 1048576,
    'webhook_payload_retention_days' => 30,
    'tax' => [
        'platform_country' => 'HU',
        'default_rate_basis_points' => 2700,
    ],
];
