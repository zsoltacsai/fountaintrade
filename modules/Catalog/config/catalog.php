<?php

declare(strict_types=1);

return [
    'images' => [
        'disk' => config('filesystems.app_files', 's3'),
        'max_bytes' => 5 * 1024 * 1024,
        'max_pixels' => 25_000_000,
        'quality' => 82,
        'cache_seconds' => 86400,
        'channel_url_seconds' => (int) env('CATALOG_CHANNEL_IMAGE_URL_SECONDS', 300),
        'sizes' => [
            'thumb' => 160,
            'medium' => 640,
            'original' => 1600,
        ],
    ],
];
