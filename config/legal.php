<?php

declare(strict_types=1);

return [
    'version' => '2026-11-29',
    'updated_at' => '2026. november 29.',
    'reviewed' => false,
    'default_locale' => 'hu',

    'documents' => [
        'terms' => [
            'file' => 'aszf.md',
            'titles' => [
                'hu' => 'Általános Szerződési Feltételek',
                'en' => 'Terms of Service',
            ],
        ],
        'privacy' => [
            'file' => 'adatkezelesi-tajekoztato.md',
            'titles' => [
                'hu' => 'Adatkezelési tájékoztató',
                'en' => 'Privacy Notice',
            ],
        ],
        'dpa' => [
            'file' => 'adatfeldolgozoi-szerzodes.md',
            'titles' => [
                'hu' => 'Adatfeldolgozói szerződés',
                'en' => 'Data Processing Agreement',
            ],
        ],
    ],

    'variables_by_locale' => [
        'en' => [
            'legal.updated_at' => '29 November 2026',
            'provider.legal_name' => '[Full legal name of the provider]',
            'provider.address' => '[Registered office]',
            'provider.tax_number' => '[Tax number]',
            'provider.registration' => '[Registration number]',
            'provider.phone' => '[Phone number]',
            'billing.period' => 'monthly',
            'availability.target' => '99.5%',
            'hosting.location' => 'Germany',
            'email.provider' => '[Email service provider]',
            'payment.provider' => '[Payment service provider]',
            'invoicing.provider' => '[Invoicing service provider]',
            'supervisory.address' => '1055 Budapest, Falk Miksa utca 9-11., Hungary',
        ],
    ],

    'variables' => [
        'legal.version' => '2026-11-29',
        'legal.updated_at' => '2026. november 29.',
        'provider.legal_name' => '[A szolgáltató teljes neve]',
        'provider.address' => '[Székhely]',
        'provider.tax_number' => '[Adószám]',
        'provider.registration' => '[Nyilvántartási szám]',
        'provider.email' => 'contact@zsoltacsai.com',
        'provider.phone' => '[Telefonszám]',
        'service.name' => 'Vendolum',
        'service.domain' => 'vendolum.com',
        'trial.days' => '14',
        'billing.period' => 'havi',
        'pricing.notice_days' => '30',
        'availability.target' => '99,5%-os',
        'termination.notice_days' => '30',
        'retention.delete_days' => '30',
        'terms.notice_days' => '30',
        'hosting.provider' => 'Contabo GmbH',
        'hosting.location' => 'Németország',
        'email.provider' => '[E-mail-szolgáltató]',
        'payment.provider' => '[Fizetési szolgáltató]',
        'invoicing.provider' => '[Számlázási szolgáltató]',
        'supervisory.address' => '1055 Budapest, Falk Miksa utca 9-11.',
        'supervisory.email' => 'ugyfelszolgalat@naih.hu',
        'supervisory.phone' => '+36 1 391 1400',
        'supervisory.web' => 'https://naih.hu',
    ],
];
