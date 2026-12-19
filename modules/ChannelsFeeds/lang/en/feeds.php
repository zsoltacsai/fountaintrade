<?php

declare(strict_types=1);

return [
    'title' => 'Product feeds',
    'description' => 'Share your catalog with price comparison sites and shopping channels through a secret feed address.',
    'back' => 'Back to channels',
    'empty' => 'No feed yet.',
    'limit' => 'You can have up to :limit feeds.',
    'format' => [
        'google_merchant' => 'Google Merchant (RSS 2.0)',
    ],
    'columns' => [
        'name' => 'Name',
        'format' => 'Format',
        'language' => 'Language',
        'currency' => 'Currency',
        'status' => 'Status',
        'actions' => 'Actions',
    ],
    'status' => [
        'enabled' => 'Active',
        'disabled' => 'Disabled',
    ],
    'create' => [
        'title' => 'New feed',
        'name' => 'Name',
        'locale' => 'Language',
        'currency' => 'Currency (ISO code, for example HUF)',
        'link_template' => 'Product page address',
        'link_hint' => 'Must start with https:// and contain {sku}, which is replaced by the product SKU.',
        'image_template' => 'Product image address',
        'image_hint' => 'Must start with https://. Use {sku} to point to a different image per product.',
        'only_in_stock' => 'Only products in stock',
        'submit' => 'Create feed',
    ],
    'locales' => [
        'hu' => 'Hungarian',
        'en' => 'English',
    ],
    'actions' => [
        'rotate' => 'New address',
        'enable' => 'Enable',
        'disable' => 'Disable',
        'delete' => 'Delete',
        'confirm_delete' => 'Delete this feed? The address stops working.',
        'confirm_rotate' => 'Create a new address? The current one stops working immediately.',
    ],
    'revealed' => [
        'title' => 'Your feed address',
        'warning' => 'Copy it now: it is shown only once. Anyone with this address can read your product feed.',
        'copy' => 'Copy to clipboard',
        'copied' => 'Copied',
        'dismiss' => 'I copied it',
    ],
    'outcome' => [
        'created' => 'The feed was created.',
        'rotated' => 'The feed has a new address.',
        'enabled' => 'The feed was enabled.',
        'disabled' => 'The feed was disabled.',
        'deleted' => 'The feed was deleted.',
    ],
    'errors' => [
        'generic' => 'The operation could not be completed.',
        'invalid_name' => 'Give a name of at most 120 characters.',
        'invalid_locale' => 'Choose Hungarian or English.',
        'invalid_currency' => 'Give a three-letter currency code.',
        'invalid_template' => 'The addresses must start with https://, must not contain spaces, and the product page address must contain {sku}.',
        'name_taken' => 'A feed with this name already exists.',
        'profile_limit_reached' => 'The feed limit is reached; delete one first.',
    ],
];
