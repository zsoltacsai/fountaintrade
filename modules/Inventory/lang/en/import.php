<?php

declare(strict_types=1);

return [
    'target' => 'Opening stock',
    'targets' => [
        'stock' => 'Opening stock',
        'stock_thresholds' => 'Minimum stock',
    ],
    'fields' => [
        'sku' => 'SKU',
        'barcode' => 'Barcode',
        'location' => 'Location',
        'quantity' => 'Quantity',
        'min_quantity' => 'Minimum stock',
    ],
    'options' => [
        'default_location' => 'Location for rows without a location',
        'default_location_help' => 'The file has no location column? Pick the location the quantities belong to. A location column in the file always wins. Left empty, the only active location is used, and with more than one active location every row needs a location column.',
        'existing_stock' => 'Rows for a product that already has stock at the location',
        'existing_stock_help' => 'Keep (default): the row is skipped, so a repeated or old file never changes stock that has started to move. Reconcile: the difference between the file and the current quantity is booked as an adjustment; use it only to correct a wrong opening import. Choosing "Skip the row" under the general options always keeps the current stock.',
        'values' => [
            'no_default_location' => 'No default (use the file or the only active location)',
            'keep' => 'Keep the current stock',
            'reconcile' => 'Book the difference as an adjustment',
        ],
    ],
    'issues' => [
        'unknown_product' => 'No product with this SKU or barcode exists in the catalog.',
        'unknown_location' => 'No location matches this code or name.',
        'ambiguous_location' => 'More than one location has this name. Use the location code.',
        'location_required' => 'The row has no location and the workspace has more than one active location. Map a location column.',
        'location_inactive' => 'The location is inactive; stock cannot be booked to it.',
        'quantity_negative' => 'The quantity cannot be negative.',
        'quantity_precision' => 'The quantity has more than three decimals.',
        'quantity_too_large' => 'The quantity is larger than the stock can hold.',
        'quantity_separator_ambiguous' => 'A single separator followed by three digits is read as a decimal point (1,500 is 1.5). Check the quantity.',
        'default_location_used' => 'The row has no location; the only active location was used.',
        'product_inactive' => 'The product is inactive.',
        'stock_already_present' => 'The product already has stock history at this location, so the row was skipped.',
        'threshold_already_set' => 'The product already has a minimum stock at this location, so the row was skipped.',
        'stock_reconciled' => 'The existing stock was corrected to the quantity in the file.',
    ],
];
