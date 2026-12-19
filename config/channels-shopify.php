<?php

declare(strict_types=1);

return [
    'api_version' => env('SHOPIFY_API_VERSION', '2025-10'),
    'live_publish' => (bool) env('SHOPIFY_LIVE_PUBLISH', false),
];
