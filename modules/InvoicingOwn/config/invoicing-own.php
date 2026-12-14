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
    'quota' => [
        'monthly_limit_key' => 'own_invoices_per_month',
        'hard_limit_multiple' => 3,
    ],
];
