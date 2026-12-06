<?php

declare(strict_types=1);

return [
    'target' => 'Customers',
    'fields' => [
        'name' => 'Name',
        'type' => 'Customer type',
        'email' => 'E-mail',
        'phone' => 'Phone',
        'tax_number' => 'Tax number',
        'country_code' => 'Country',
        'postal_code' => 'Postal code',
        'city' => 'City',
        'address_line' => 'Address',
        'notes' => 'Notes',
        'active' => 'Active',
    ],
    'options' => [
        'default_type' => 'Customer type when the file has none',
        'default_type_help' => 'Automatic: no tax number means private person, a Hungarian tax number means domestic company; anything else needs the type column.',
        'fallback_key' => 'Match rows without tax number and e-mail by name and address',
        'fallback_key_help' => 'Off by default. When on, the name, postal code, city and address together identify the customer, and the rows are flagged with a warning.',
        'values' => [
            'auto' => 'Automatic',
            'off' => 'Off',
            'on' => 'On',
        ],
    ],
    'issues' => [
        'type_required' => 'The customer type cannot be inferred. Map a type column or choose a default type.',
        'fallback_key_used' => 'The row was matched by name and address.',
    ],
];
