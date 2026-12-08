<?php

declare(strict_types=1);

return [
    'images' => [
        'disk' => 's3',
        'max_bytes' => 5 * 1024 * 1024,
        'max_pixels' => 25_000_000,
        'quality' => 82,
        'cache_seconds' => 86400,
        'sizes' => [
            'thumb' => 160,
            'medium' => 640,
            'original' => 1600,
        ],
    ],
];
