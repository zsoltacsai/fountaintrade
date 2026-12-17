<?php

declare(strict_types=1);

return [
    'profile_enabled' => filter_var(env('INVOICING_HU_PROFILE_ENABLED', false), FILTER_VALIDATE_BOOL),
    'foreign_currencies' => ['EUR', 'USD'],
    'exchange_rates' => [
        'import_enabled' => filter_var(env('INVOICING_HU_RATE_IMPORT_ENABLED', false), FILTER_VALIDATE_BOOL),
        'lookback_days' => 10,
        'ecb_url' => 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml',
        'ecb_history_url' => 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml',
        'mnb_url' => 'http://www.mnb.hu/arfolyamok.asmx',
    ],
    'nav' => [
        'production_enabled' => filter_var(env('INVOICING_HU_NAV_PRODUCTION_ENABLED', false), FILTER_VALIDATE_BOOL),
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
