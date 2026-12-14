<?php

declare(strict_types=1);

return [
    'target' => 'Bills of materials',
    'fields' => [
        'output_sku' => 'Output product SKU',
        'output_quantity' => 'Batch size (output quantity)',
        'component_sku' => 'Component SKU',
        'quantity' => 'Component quantity',
        'loss_percent' => 'Loss (%)',
    ],
    'options' => [
        'fulfilment' => 'Fulfilment of the imported bills of materials',
        'fulfilment_help' => 'Make to stock: the product is produced on a production order. Assemble on sale: the components are taken from stock when the product is sold. The imported drafts are never activated automatically.',
        'values' => [
            'make_to_stock' => 'Make to stock',
            'assemble_on_sale' => 'Assemble on sale',
        ],
    ],
    'issues' => [
        'unknown_product' => 'No product with this SKU exists in the catalog.',
        'product_archived' => 'The product is archived and cannot be used in a bill of materials.',
        'self_component' => 'A product cannot be a component of itself.',
        'quantity_not_positive' => 'The quantity must be greater than zero.',
        'quantity_precision' => 'The quantity has more than three decimals (the loss has more than two).',
        'quantity_too_large' => 'The quantity is too large.',
        'loss_out_of_range' => 'The loss must be below 100 percent.',
        'draft_exists' => 'The product already has a draft version that was not created by this import. Finish or delete it first.',
        'output_quantity_mismatch' => 'The batch size differs from the one given in the earlier rows of the same product.',
        'component_already_listed' => 'The component is already in the draft created by this import, so the row was skipped.',
        'new_version_of_active' => 'The product has an active bill of materials; the import creates a new draft version that you have to activate yourself.',
        'import_unavailable' => 'The bills of materials import is not available for this workspace (feature switched off or module not in the plan).',
        'import_not_permitted' => 'The user who started the import no longer has the permission to manage bills of materials.',
    ],
];
