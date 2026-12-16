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
    'catalog' => [
        'load' => 'Load v3 invoice blocks and bank accounts',
        'loading' => 'Loading…',
        'unavailable' => 'Billingo v3 settings are unavailable right now.',
        'block_placeholder' => 'Choose an invoice block',
        'bank_placeholder' => 'Choose a bank account',
    ],
    'seller_verification' => [
        'verify' => 'Verify seller details',
        'verified' => 'Billingo seller details match the tenant invoice profile.',
        'pending' => 'Seller details have not been verified yet.',
        'unavailable' => 'Billingo seller details cannot be verified right now.',
        'mismatch' => 'The Billingo profile or bank account does not match the tenant invoice profile.',
    ],
    'settings' => [
        'title' => 'Invoice settings',
        'invoice_block' => 'Invoice block ID',
        'bank_account' => 'Seller bank account ID',
    ],
    'errors' => [
        'vat_code_mismatch' => 'The Billingo VAT code must match the VAT rate: a percentage code needs the same rate, other codes only apply to a 0% rate.',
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
        'unavailable' => 'Billingo partner could not be checked right now. Try again later.',
        'mismatch' => 'The Billingo partner does not match the buyer on this invoice (name or tax number).',
    ],
];
