<?php

declare(strict_types=1);

use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;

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
    'nav' => [
        'software' => [
            'id' => env('NAV_SOFTWARE_ID', NavSoftwareIdentifier::PLACEHOLDER),
            'name' => env('NAV_SOFTWARE_NAME', 'Vendolum'),
            'operation' => env('NAV_SOFTWARE_OPERATION', 'ONLINE_SERVICE'),
            'main_version' => env('NAV_SOFTWARE_MAIN_VERSION', '2.0'),
            'dev_name' => env('NAV_SOFTWARE_DEV_NAME', 'Fountainbridge'),
            'dev_contact' => env('NAV_SOFTWARE_DEV_CONTACT', 'contact@vendolum.com'),
            'country_code' => env('NAV_SOFTWARE_DEV_COUNTRY', 'HU'),
            'tax_number' => env('NAV_SOFTWARE_DEV_TAX_NUMBER'),
        ],
    ],
];
