<?php

declare(strict_types=1);

$list = static fn (string $value): array => array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => $item !== ''));

return [
    'queues' => $list((string) env('MONITORING_QUEUES', 'critical,default,invoicing,channels,feeds,ai,mail')),

    'version' => env('FT_VERSION', 'dev'),

    'exception_window_minutes' => (int) env('MONITORING_EXCEPTION_WINDOW', 5),
];
