<?php

declare(strict_types=1);

return [
    'title' => 'Billingo settings',
    'nav' => 'Billingo settings',
    'description' => 'Configure invoice blocks, VAT codes and customer partners for this tenant.',
    'save' => 'Save',
    'delete' => 'Delete',
    'saved' => 'Billingo settings saved.',
    'deleted' => 'Billingo mapping deleted.',
    'settings' => [
        'title' => 'Invoice settings',
        'invoice_block' => 'Invoice block ID',
        'bank_account' => 'Seller bank account ID',
    ],
    'vat' => [
        'title' => 'VAT code mappings',
        'empty' => 'No VAT mappings are configured.',
        'canonical_code' => 'Canonical VAT rate code',
        'rate_basis_points' => 'Rate in basis points',
        'provider_code' => 'Billingo VAT code',
    ],
    'partner' => [
        'title' => 'Customer partner mapping',
        'empty' => 'Create an invoice before assigning a Billingo partner.',
        'invoice' => 'Invoice customer',
        'provider_id' => 'Billingo partner ID',
    ],
];
