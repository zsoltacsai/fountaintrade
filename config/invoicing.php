<?php

declare(strict_types=1);

$platformTenantId = env('INVOICING_PLATFORM_TENANT_ID');

return [
    'retention' => [
        'platform_tenant_id' => $platformTenantId === null || (is_string($platformTenantId) && trim($platformTenantId) === '') ? null : $platformTenantId,
        'platform_years' => env('INVOICING_PLATFORM_RETENTION_YEARS', 13),
        'tenant_export_days' => env('INVOICING_TENANT_EXPORT_DAYS', 90),
        'object_lock' => [
            'enabled' => env('INVOICING_PLATFORM_OBJECT_LOCK_ENABLED', false),
            'mode' => env('INVOICING_PLATFORM_OBJECT_LOCK_MODE', 'COMPLIANCE'),
        ],
    ],
];
