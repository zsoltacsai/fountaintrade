<?php

declare(strict_types=1);

return [
    'profile_enabled' => false,
    'nav' => [
        'production_enabled' => false,
        'requests_per_second' => 10,
        'payload_disk' => 's3',
        'electronic_invoice_hash' => true,
        'breaker' => [
            'threshold' => 3,
            'window_seconds' => 60,
            'probe_seconds' => 30,
        ],
    ],
];
