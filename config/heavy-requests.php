<?php

declare(strict_types=1);

return [

    'store' => env('HEAVY_REQUESTS_STORE'),

    'per_tenant' => (int) env('HEAVY_REQUESTS_PER_TENANT', 1),

    'global' => (int) env('HEAVY_REQUESTS_GLOBAL', 6),

    'lock_seconds' => (int) env('HEAVY_REQUESTS_LOCK_SECONDS', 150),

    'retry_after_seconds' => (int) env('HEAVY_REQUESTS_RETRY_AFTER', 5),

];
