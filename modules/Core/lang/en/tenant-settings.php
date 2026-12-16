<?php

declare(strict_types=1);

return [
    'title' => 'Workspace settings',
    'nav' => 'Workspace',
    'description' => 'Manage the name, language and business profile of this workspace.',
    'saved' => 'Workspace settings saved.',
    'profile_saved' => 'Business profile saved.',
    'read_only' => 'You can view these settings, but only owners can change them.',
    'general' => [
        'title' => 'General',
        'description' => 'The name and default language of the workspace.',
        'name' => 'Workspace name',
        'locale' => 'Default language',
        'locale_inherit' => 'Follow the country default',
        'country' => 'Country',
        'currency' => 'Currency',
        'country_help' => 'The country and currency are set at registration and cannot be changed here.',
        'default_country' => 'Default country for addresses',
        'default_country_inherit' => 'Follow the company country',
        'default_country_help' => 'New customers, suppliers and locations start with this country. You can still change it on each record.',
        'save' => 'Save',
    ],
    'profile' => [
        'title' => 'Business profile',
        'description' => 'Contact details, invoicing defaults and the time zone of the workspace.',
        'legal_name' => 'Legal name',
        'legal_name_help' => 'The legal name, tax number and address are part of the invoicing data and are not edited here.',
        'short_name' => 'Short name',
        'contact_name' => 'Contact person',
        'contact_email' => 'Contact email address',
        'contact_phone' => 'Contact phone number',
        'invoice_notification_email' => 'Invoice notification email address',
        'payment_method' => 'Default payment method',
        'payment_terms' => 'Payment term (days)',
        'timezone' => 'Time zone',
        'timezone_help' => 'Times are shown in this time zone, for example on receipts. Daily closing is not affected.',
        'save' => 'Save profile',
        'missing' => [
            'title' => 'No business profile',
            'description' => 'This workspace has no business profile yet, so there is nothing to edit here.',
        ],
    ],
    'payment_methods' => [
        'transfer' => 'Bank transfer',
        'cash' => 'Cash',
        'card' => 'Card',
    ],
];
