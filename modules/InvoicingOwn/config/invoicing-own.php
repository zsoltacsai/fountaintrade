<?php

declare(strict_types=1);

return [
    'issuance_enabled' => false,
    'declarations_version' => '2026-12-14-draft',
    'approved_declarations_versions' => [],
    'numbering_confirmed' => false,
    'declarations' => [
        'taxable_person',
        'registered_in_online_invoicing',
        'retention_is_tenant_responsibility',
        'buyer_consent_for_electronic_invoice',
    ],
    'declarations_by_country' => [
        'US' => [
            'authorized_to_issue_invoices',
            'tax_obligations_are_tenant_responsibility',
            'retention_is_tenant_responsibility',
            'profile_confirmation_pending',
        ],
        'GB' => [
            'authorized_to_issue_invoices',
            'tax_obligations_are_tenant_responsibility',
            'retention_is_tenant_responsibility',
            'profile_confirmation_pending_uk',
        ],
    ],
    'quota' => [
        'monthly_limit_key' => 'own_invoices_per_month',
        'hard_limit_multiple' => 3,
    ],
    'pdf_download_hardened' => false,
    'pdf' => [
        'staging_disk' => config('filesystems.app_files', 's3'),
        'completion_budget_seconds' => 45,
        'work_directory' => storage_path('app/own-pdf/work'),
        'chroot' => storage_path('app/own-pdf/chroot'),
        'pending_alert_minutes' => 15,
        'pending_min_age_seconds' => 60,
        'staging_retention_hours' => 24,
    ],
    'program' => [
        'name' => 'Vendolum Számlázó',
        'identifier' => 'vendolum-own-invoicer',
    ],
    'deadlines' => [
        'stuck_hours' => 4,
        'block_hours' => 24,
        'urgent_hours' => 40,
        'rejected_working_days' => 3,
    ],
    'reporting' => [
        'manual_retry_limit' => 5,
        'manual_retry_cooldown_seconds' => 300,
    ],
    'documentation_version' => '1.0.4',
    'exports' => [
        'disk' => 's3',
        'chunk_size' => 100,
        'max_documents' => 20000,
        'retention_days' => 7,
        'include_private_buyer_data' => true,
        'work_directory' => storage_path('app/own-export/work'),
    ],
    'branding' => [
        'footer_max_length' => 500,
        'logo_max_upload_bytes' => 1_048_576,
        'logo_max_source_pixels' => 4000,
        'logo_max_width' => 600,
        'logo_max_height' => 200,
        'logo_max_stored_bytes' => 60_000,
    ],
];
