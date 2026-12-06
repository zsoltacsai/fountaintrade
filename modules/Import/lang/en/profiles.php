<?php

declare(strict_types=1);

return [
    'jutasoft_stock_list' => [
        'name' => 'JutaSoft: stock list (XLSX)',
        'description' => 'The "Raktárkészlet lista" export: preface rows, header row, summary rows at the end. Unit price is gross, purchase price is net, consignment stock is not imported.',
    ],
    'axelpro_product_export' => [
        'name' => 'Axel Pro: product export (XLS/XLSX)',
        'description' => 'The product export with net and gross sale prices. The VAT rate is derived from the gross/net ratio (27%, 18% or 5%, strict tolerance); a mismatch is a row error. Barcode is the key when the SKU is empty.',
    ],
    'options' => [
        'skip_placeholder_rows' => [
            'label' => 'Placeholder rows',
            'help' => 'Rows whose short numeric barcode equals the item code and whose stock and prices are all zero are placeholders. They are left out and counted in the summary.',
            'on' => 'Leave them out',
            'off' => 'Import them as ordinary rows',
        ],
    ],
];
