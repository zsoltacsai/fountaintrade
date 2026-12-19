<?php

declare(strict_types=1);

return [
    'limits' => [
        'user_per_minute' => 60,
        'key_per_minute' => 60,
        'tenant_per_minute' => 120,
    ],
    'calls' => [
        'retention_days' => 180,
    ],
    'models' => [
        'default' => 'fake',
        'profiles' => [
            'fake' => ['driver' => 'fake'],
        ],
    ],
    'proposals' => [
        'ttl_hours' => 24,
        'max_pending' => 20,
        'retention_days' => 90,
    ],
];
