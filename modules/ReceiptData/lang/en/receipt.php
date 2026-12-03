<?php

declare(strict_types=1);

return [
    'nav' => 'NAV eReceipt',
    'title' => 'NAV eReceipt reporting',
    'description' => 'Prepare daily, aggregated receipt data reporting for Hungarian workspaces.',
    'sandbox_title' => 'Sandbox connection',
    'sandbox_description' => 'This check requests an authentication token only. It does not submit receipt data.',
    'credentials' => 'Configure NAV technical access',
    'test_connection' => 'Check eReceipt sandbox connection',
    'configured' => 'NAV technical access is configured.',
    'not_configured' => 'Configure the NAV technical user first.',
    'connection_success' => 'The eReceipt sandbox accepted the technical user.',
    'connection_failed' => 'The eReceipt sandbox connection or authentication failed. Response details are not shown.',
    'scope_note' => 'Submission uses daily aggregates. Previewing and sending receipt and modifying-document data is a separate development step.',
    'preview_title' => 'Daily aggregate preview',
    'preview_description' => 'Daily POS sales and returns grouped by VAT rate.',
    'date' => 'Date',
    'sales_count' => 'Sales documents',
    'modifications_count' => 'Return documents',
    'sales' => 'Sales',
    'modifications' => 'Returns',
    'vat_rate' => 'VAT rate',
    'total' => 'Total',
    'not_ready_title' => 'NAV submission is not enabled yet',
    'preview_disclaimer' => 'This is an internal preview, not a NAV submission payload. A VAT rate does not replace a NAV category code; NAV mappings for serial numbers and modifying documents are still missing.',
    'preview_unavailable' => 'The preview is available only for daily turnover recorded in HUF. Foreign-currency turnover needs an exchange-rate and conversion rule.',
    'blockers' => [
        'receipt_serial_mapping' => 'POS document numbers must be mapped to the receipt serial numbers required by NAV.',
        'nav_vat_category_mapping' => 'NAV VAT category codes must be fetched and mapped using tenant data.',
        'modifying_document_serials' => 'NAV serial numbers for return modifying documents are missing.',
        'issuing_software_registration' => 'The reporting software must be registered with NAV.',
    ],
];
