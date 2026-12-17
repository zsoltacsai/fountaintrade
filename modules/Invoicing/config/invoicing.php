<?php

declare(strict_types=1);

use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;

return [
    'providers' => [],
    'legacy_provider_codes' => ['billingo', 'szamlazz'],
    'rejection_grace_seconds' => 900,
    'pdf' => [
        'disk' => config('filesystems.app_files', 's3'),
    ],
    'retention' => [
        'platform_tenant_id' => null,
        'platform_years' => 13,
        'tenant_export_days' => 90,
        'object_lock' => [
            'enabled' => false,
            'mode' => 'COMPLIANCE',
        ],
    ],
    'nav' => [
        'software' => [
            'id' => NavSoftwareIdentifier::PLACEHOLDER,
            'name' => 'Vendolum',
            'operation' => 'ONLINE_SERVICE',
            'main_version' => '2.0',
            'dev_name' => 'Fountainbridge',
            'dev_contact' => 'contact@vendolum.com',
            'country_code' => 'HU',
            'tax_number' => null,
        ],
    ],
    'delivery' => [
        'max_recipients' => 3,
        'max_message_characters' => 1000,
        'max_pdf_bytes' => 10485760,
        'retention_days' => 730,
        'per_invoice_per_hour' => 6,
        'per_tenant_per_hour' => 120,
        'redispatch_after_minutes' => 10,
        'sending_unconfirmed_after_minutes' => 30,
        'queued_expires_after_hours' => 24,
    ],
    'development_issuer' => [
        'enabled' => false,
    ],
    'private_api' => [
        'flag' => 'invoicing.private-api',
        'version' => 'v1',
        'prefix' => 'api/private/v1',
        'token_prefix' => 'vdl',
        'max_body_bytes' => 262144,
        'default_token_days' => 90,
        'max_token_days' => 365,
        'max_grant_days' => 365,
        'max_active_tokens' => 3,
        'rotation_overlap_days' => 7,
        'daily_issue_limit' => 200,
        'call_retention_days' => 180,
        'limits' => [
            'miss_per_minute' => 30,
            'per_minute' => 60,
            'write_per_minute' => 20,
            'issue_per_minute' => 20,
        ],
    ],
];
