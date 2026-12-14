<?php

declare(strict_types=1);

return [
    'title' => 'Own invoicer',
    'description' => 'Issue invoices from this system instead of an external invoicing provider.',
    'activated' => 'Own invoicer activated.',
    'deactivated' => 'Own invoicer deactivated.',
    'status' => [
        'active' => 'Active',
        'inactive' => 'Not active',
        'issuance_off' => 'Issuing is switched off on this installation. Activation is recorded, but no invoice can be issued yet.',
        'declarations_unapproved' => 'The declaration wording is not approved for production yet, so the own invoicer cannot be activated here.',
        'no_profile' => 'No invoicing country profile exists for your company country, so the own invoicer cannot be activated.',
    ],
    'profile' => [
        'heading' => 'Country profile',
        'performs' => 'What the system does',
        'does_not_perform' => 'What the system does not do',
        'readiness' => 'Missing before issuing',
    ],
    'declarations' => [
        'heading' => 'Declarations',
        'version' => 'Wording version: :version',
        'items' => [
            'taxable_person' => 'I confirm that the company is a taxable person for the invoices it issues.',
            'registered_in_online_invoicing' => 'I confirm that the company is registered in the tax authority online invoicing system where it is required.',
            'retention_is_tenant_responsibility' => 'I acknowledge that retaining the invoices for the legal period is the company\'s responsibility.',
            'buyer_consent_for_electronic_invoice' => 'I confirm that buyers have agreed to receive electronic invoices where this is required.',
        ],
    ],
    'password' => 'Confirm your password',
    'activate' => 'Activate',
    'deactivate' => 'Deactivate',
    'errors' => [
        'password_invalid' => 'The password is incorrect.',
        'declarations_not_approved' => 'The declaration wording has not been approved for production use yet.',
        'no_country_profile' => 'There is no invoicing profile for your company country.',
        'declarations_incomplete' => 'Every declaration must be accepted.',
    ],
];
