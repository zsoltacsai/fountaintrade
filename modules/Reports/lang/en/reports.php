<?php

declare(strict_types=1);

return [
    'nav' => 'Reports',
    'title' => 'Reports',
    'description' => 'Read-only sales, purchasing, invoicing and stock reports.',
    'period' => [
        'from' => 'From',
        'to' => 'To',
        'apply' => 'Apply',
        'default_note' => 'The default period is the current month.',
    ],
    'summary' => [
        'sales' => 'Sales',
        'purchases' => 'Purchases',
        'invoices' => 'Issued invoices',
        'invoices_storno' => 'Reported separately: storno invoices',
    ],
    'labels' => [
        'other_currencies' => 'Documents in other currencies (count), not included in the totals: :list',
        'count' => 'Count',
        'net' => 'Net',
        'vat' => 'VAT',
        'gross' => 'Gross',
        'returns' => 'Returns (gross)',
        'turnover' => 'Net turnover (gross)',
        'quantity' => 'Quantity',
        'date' => 'Date',
        'supplier' => 'Supplier',
        'received_at' => 'Received at',
        'location' => 'Location',
        'sku' => 'SKU',
        'product' => 'Product',
        'receipt' => 'Receipt',
    ],
    'sales' => [
        'daily_title' => 'Daily sales',
        'top_title' => 'Top products',
        'empty' => 'There are no sales in the period.',
    ],
    'purchases' => [
        'title' => 'Goods receipts',
        'empty' => 'There are no goods receipts in the period.',
    ],
    'stock' => [
        'title' => 'Stock on hand',
        'empty' => 'There is no stock on hand.',
    ],
    'export' => [
        'title' => 'CSV export',
        'sales' => 'Export sales',
        'purchases' => 'Export purchases',
        'stock' => 'Export stock',
    ],
    'help' => [
        'nav' => 'Reports help',
        'title' => 'Reports help',
        'intro' => 'The reports page shows read-only figures for the chosen period and the current stock on hand. Amounts are in the workspace currency.',
        'sales' => 'Daily sales and the top ten products come from the point of sale, including manual and catalogue lines. The sales amounts are the gross sales before returns; returns are shown in their own column on the day they were taken back, and the net turnover is the difference, matching the daily closing.',
        'purchases' => 'Goods receipts come from purchasing; the supplier name is the snapshot stored on the receipt.',
        'invoices' => 'Issued invoices are counted and summed by the day they were issued; drafts and invoices the provider has not accepted yet are left out. Storno invoices are shown in their own line with a negative amount and do not change the issued total.',
        'stock' => 'Stock on hand lists the current quantity per location and product.',
        'export' => 'The CSV files use a semicolon separator and UTF-8 encoding, so they open cleanly in a spreadsheet.',
        'permissions' => 'The Owner, the Manager and the Accountant can open and export the reports.',
    ],
    'errors' => [
        'invalid_period' => 'The period is invalid: the start must not be after the end and it must be at most 366 days.',
    ],
];
