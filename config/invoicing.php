<?php

declare(strict_types=1);

$platformTenantId = env('INVOICING_PLATFORM_TENANT_ID');

return [
    'retention' => [
        'platform_tenant_id' => $platformTenantId === null || (is_string($platformTenantId) && trim($platformTenantId) === '') ? null : $platformTenantId,
        'platform_years' => env('INVOICING_PLATFORM_RETENTION_YEARS', 13),
    ],
];
