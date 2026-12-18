<?php

declare(strict_types=1);

return [
    'profile_enabled' => false,
    'foreign_currencies' => ['EUR', 'USD'],
    'exchange_rates' => [
        'import_enabled' => false,
        'lookback_days' => 10,
        'ecb_url' => 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml',
        'ecb_history_url' => 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml',
        'mnb_url' => 'https://www.mnb.hu/arfolyamok.asmx',
        'max_response_bytes' => 4194304,
    ],
    'incoming' => [
        'disk' => 's3',
        'initial_days' => 90,
        'overlap_days' => 2,
        'window_days' => 35,
        'max_pages_per_window' => 200,
        'max_details_per_run' => 500,
        'retention_years' => 8,
    ],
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
