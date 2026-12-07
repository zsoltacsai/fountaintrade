<?php

declare(strict_types=1);

$list = static fn (string $value): array => array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => $item !== ''));

return [

    'token' => env('HEALTH_TOKEN'),

    'allowed_networks' => $list((string) env('HEALTH_ALLOWED_NETWORKS', '127.0.0.0/8,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16')),

    'trusted_proxies' => $list((string) env('TRUSTED_PROXIES', '127.0.0.0/8,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16')),

    'storage_disk' => env('HEALTH_STORAGE_DISK', env('FILESYSTEM_DISK', 'local')),

    'storage_probe_directory' => 'health',

    'critical_queues' => $list((string) env('DEPLOY_CRITICAL_QUEUES', 'critical,invoicing')),

    'smoke_timeout' => (int) env('SMOKE_TIMEOUT', 10),

];
