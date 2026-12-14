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
    'series' => [
        'heading' => 'Invoice number series',
        'opened' => 'Number series opened.',
        'closed' => 'Number series closed.',
        'prefix' => 'Prefix',
        'pattern' => 'Pattern',
        'year' => 'Year',
        'sequence_width' => 'Sequence digits',
        'open' => 'Open the series',
        'close' => 'Close',
        'next' => 'Next number: :next',
        'closed_label' => 'Closed',
        'unconfirmed' => 'The numbering pattern has not been confirmed by the accountant yet, so a series cannot be opened in production.',
        'errors' => [
            'numbering_not_confirmed' => 'The numbering pattern has not been confirmed for production use yet.',
            'not_activated' => 'Activate the own invoicer before opening a series.',
            'open_series_exists' => 'Close the open series before opening a new one.',
            'prefix_taken' => 'This prefix was already used by a series of the company.',
            'series_closed' => 'The series is already closed and cannot be reopened.',
            'profile_rejects_numbering' => 'The country profile does not accept this numbering.',
            'invalid_numbering' => 'The prefix, pattern, year or digit count is not valid.',
        ],
    ],
    'errors' => [
        'password_invalid' => 'The password is incorrect.',
        'declarations_not_approved' => 'The declaration wording has not been approved for production use yet.',
        'no_country_profile' => 'There is no invoicing profile for your company country.',
        'declarations_incomplete' => 'Every declaration must be accepted.',
    ],
];
