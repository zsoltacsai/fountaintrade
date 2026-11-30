<?php

declare(strict_types=1);

return [
    'nav' => 'Products',
    'title' => 'Products',
    'description' => 'The product catalogue of this workspace.',
    'created' => 'Product :name created.',
    'updated' => 'Product :name updated.',
    'deleted' => 'Product :name deleted.',
    'empty' => 'There are no products yet. Add the first one above.',
    'inactive' => 'Inactive',
    'form' => [
        'sku' => 'SKU',
        'sku_placeholder' => 'e.g. COF-500',
        'name' => 'Name',
        'name_placeholder' => 'Product name',
        'type' => 'Product type',
        'type_help' => 'Raw materials are purchased, semi-finished products are made and used in other products, finished products are sold.',
        'description' => 'Description',
        'description_placeholder' => 'Optional notes about the product',
        'active' => 'Active',
        'active_help' => 'Only active products appear in sales and stock lists.',
        'create' => 'Add product',
        'update' => 'Save changes',
        'cancel' => 'Cancel',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ],
    'delete_confirm' => 'Are you sure you want to delete :name?',
    'types' => [
        'raw_material' => 'Raw material',
        'semi_finished' => 'Semi-finished product',
        'finished_good' => 'Finished product',
    ],
];
