<?php

declare(strict_types=1);

return [
    'target' => 'Products',
    'fields' => [
        'sku' => 'SKU',
        'name' => 'Name',
        'type' => 'Product type',
        'category' => 'Category',
        'description' => 'Description',
        'active' => 'Active',
    ],
    'options' => [
        'default_type' => 'Product type when the file has none',
        'default_type_help' => 'Applied to new products only; existing products keep their type unless the file has a type column.',
    ],
    'issues' => [
        'unknown_category' => 'The category does not exist. Create it first or fix the name.',
        'limit_exceeded' => 'The product limit of the current plan would be exceeded.',
    ],
];
