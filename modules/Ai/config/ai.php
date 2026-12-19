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
    'stock' => [
        'window_days' => 30,
        'recent_days' => 7,
        'dead_stock_days' => 90,
        'soon_out_days' => 7,
        'critical_out_days' => 3,
        'reorder_days' => 14,
        'depletion_factor' => '2',
        'jump_factor' => '10',
        'jump_min_movements' => 5,
        'history_limit' => 50,
        'max_pairs' => 100,
        'max_findings' => 200,
    ],
    'proposals' => [
        'ttl_hours' => 24,
        'max_pending' => 20,
        'retention_days' => 90,
    ],
];
