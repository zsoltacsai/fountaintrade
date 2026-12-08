<?php

declare(strict_types=1);

return [
    'target' => 'Products',
    'fields' => [
        'sku' => 'SKU',
        'name' => 'Name',
        'type' => 'Product type',
        'category' => 'Category',
        'brand' => 'Brand',
        'description' => 'Description',
        'active' => 'Active',
        'barcode' => 'Barcode (primary)',
        'secondary_barcodes' => 'Additional barcodes',
        'unit' => 'Unit',
        'sale_price_net' => 'Sale price (net)',
        'sale_price_gross' => 'Sale price (gross)',
        'purchase_price_net' => 'Purchase price (net)',
        'vat_rate' => 'VAT rate or status',
    ],
    'options' => [
        'default_type' => 'Product type when the file has none',
        'default_type_help' => 'Applied to new products only; existing products keep their type unless the file has a type column.',
        'create_missing' => 'Create missing categories and brands',
        'create_missing_help' => 'When on, an unknown category or brand name is created by the run (audited); otherwise the row is rejected. Reverting the run does not delete the created categories and brands.',
        'sku_from_barcode' => 'Use the barcode when the SKU is empty',
        'sku_from_barcode_help' => 'Rows without a SKU are matched by their barcode; a new product gets the barcode as its SKU.',
        'off' => 'Off',
        'on' => 'On',
    ],
    'issues' => [
        'unknown_category' => 'The category does not exist. Create it first or fix the name.',
        'unknown_brand' => 'The brand does not exist. Create it first or fix the name.',
        'limit_exceeded' => 'The product limit of the current plan would be exceeded.',
        'product_archived' => 'The product is archived. Restore it before importing it again.',
        'invalid_barcode' => 'The barcode must contain digits only (4 to 32 digits).',
        'duplicate_barcode' => 'The barcode already belongs to another product.',
        'duplicate_barcode_in_file' => 'The same barcode appears earlier in the file on a different product.',
        'barcode_checksum' => 'The barcode check digit does not match; the barcode was imported as is.',
        'category_restored' => 'The category is archived; applying the import restores it.',
        'brand_restored' => 'The brand is archived; applying the import restores it.',
        'negative_price' => 'The price cannot be negative.',
        'invalid_price' => 'The price is not a valid amount.',
        'unknown_vat_rate' => 'The VAT rate or status is not known (use 27%, 18%, 5%, 0%, AAM or TAM).',
        'price_vat_mismatch' => 'The net and gross prices contradict the VAT rate.',
    ],
];
