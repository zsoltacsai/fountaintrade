<?php

declare(strict_types=1);

return [
    'dsn' => env('ERROR_REPORTING_DSN'),

    'sample_rate' => (float) env('ERROR_REPORTING_SAMPLE_RATE', 1.0),

    'dedupe_seconds' => (int) env('ERROR_REPORTING_DEDUPE_SECONDS', 60),

    'timeout' => (int) env('ERROR_REPORTING_TIMEOUT', 2),

    'environment' => env('ERROR_REPORTING_ENVIRONMENT', env('APP_ENV', 'production')),

    'release' => env('FT_VERSION', 'dev'),

    'max_message_length' => 1000,

    'max_frames' => 40,
];
