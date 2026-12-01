<?php

declare(strict_types=1);

return [
    'nav' => 'Invoices',
    'title' => 'Draft invoices',
    'description' => 'Tenant-scoped draft invoices with a frozen buyer snapshot.',
    'drafted' => 'Invoice #:id drafted.',
    'updated' => 'Invoice #:id updated.',
    'deleted' => 'Invoice #:id deleted.',
    'empty' => 'There are no draft invoices yet.',
    'delete_confirm' => 'Delete draft invoice #:id?',
    'help' => [
        'nav' => 'Invoicing help',
        'title' => 'Invoicing help',
        'intro' => 'This screen manages draft invoices. A draft is not an issued invoice: there is no invoice number, no numbering series and no PDF yet.',
        'buyer' => 'The buyer data (name, tax number, country, postal code, city, address) is copied onto the invoice as a snapshot. Editing the invoice later does not touch any other record.',
        'lines' => 'Each line has a description, a quantity, a net unit price and a VAT rate. The net, VAT and gross amounts are calculated by the central VAT calculator in the workspace currency.',
        'permissions' => 'The Owner and the Manager can manage drafts. Issuing, numbering, providers and PDF generation come in later slices.',
    ],
    'form' => [
        'buyer_name' => 'Buyer name',
        'buyer_name_placeholder' => 'Buyer or company name',
        'buyer_tax_number' => 'Tax number',
        'buyer_tax_number_placeholder' => 'e.g. 12345678-1-23',
        'buyer_country' => 'Country code',
        'buyer_postal_code' => 'Postal code',
        'buyer_city' => 'City',
        'buyer_address_line' => 'Address',
        'note' => 'Note',
        'note_placeholder' => 'Optional note on the draft',
        'lines' => 'Lines',
        'add_line' => 'Add line',
        'description' => 'Description',
        'description_placeholder' => 'Line description',
        'quantity' => 'Quantity',
        'unit_price' => 'Unit net price',
        'vat_rate' => 'VAT rate',
        'create' => 'Create draft',
        'update' => 'Save changes',
        'cancel' => 'Cancel',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ],
    'totals' => [
        'net' => 'Net',
        'vat' => 'VAT',
        'gross' => 'Gross',
    ],
    'statuses' => [
        'draft' => 'Draft',
    ],
    'errors' => [
        'empty_lines' => 'Add at least one line.',
        'invalid_line' => 'A line is invalid: check the description, the quantity and the unit price.',
        'unknown_tenant' => 'The workspace could not be resolved.',
    ],
];
