<?php

declare(strict_types=1);

return [
    'eu_countries' => [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
        'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'IS', 'LI', 'NO',
    ],

    'us_state_laws' => [
        'CA' => 'CCPA/CPRA',
        'CO' => 'CPA',
        'CT' => 'CTDPA',
        'MT' => 'MCDPA',
        'OR' => 'OCPA',
        'TX' => 'TDPSA',
        'UT' => 'UCPA',
        'VA' => 'VCDPA',
        'DE' => 'DPDPA',
        'IA' => 'ICDPA',
        'IN' => 'INDPA',
        'KY' => 'KCDPA',
        'MD' => 'MODPA',
        'MN' => 'MNCDPA',
        'NE' => 'NDPA',
        'NH' => 'NHPA',
        'NJ' => 'NJDPA',
        'RI' => 'RIDPA',
        'TN' => 'TIPA',
    ],

    'unverified_us_state_laws' => ['DE', 'IA', 'IN', 'KY', 'MD', 'MN', 'NE', 'NH', 'NJ', 'RI', 'TN'],

    'verified_retention_countries' => ['HU'],

    'accounting_retention_years' => [
        'HU' => 8,
    ],

    'regimes' => [
        'eu' => [
            'laws' => ['GDPR (EU) 2016/679'],
            'authority' => [
                'name' => 'European Data Protection Board (member authorities)',
                'url' => 'https://www.edpb.europa.eu/about-edpb/about-edpb/members_en',
            ],
            'request_deadline_days' => 30,
            'request_extension_days' => 60,
            'breach_notice_hours' => 72,
            'consent_model' => 'opt_in',
            'honors_gpc' => true,
            'requires_sale_opt_out' => false,
            'transfer_mechanism' => 'scc',
            'accounting_retention_years' => 8,
            'dpa_annex' => 'eu',
        ],
        'uk' => [
            'laws' => ['UK GDPR', 'Data Protection Act 2018', 'PECR'],
            'authority' => [
                'name' => 'Information Commissioner\'s Office (ICO)',
                'url' => 'https://ico.org.uk',
            ],
            'request_deadline_days' => 30,
            'request_extension_days' => 60,
            'breach_notice_hours' => 72,
            'consent_model' => 'opt_in',
            'honors_gpc' => true,
            'requires_sale_opt_out' => false,
            'transfer_mechanism' => 'uk_addendum',
            'accounting_retention_years' => 6,
            'dpa_annex' => 'uk',
        ],
        'us' => [
            'laws' => ['State consumer privacy laws'],
            'authority' => [
                'name' => 'State attorney general',
                'url' => 'https://www.usa.gov/state-attorney-general',
            ],
            'request_deadline_days' => 45,
            'request_extension_days' => 45,
            'breach_notice_hours' => null,
            'consent_model' => 'opt_out',
            'honors_gpc' => true,
            'requires_sale_opt_out' => true,
            'transfer_mechanism' => 'contractual_terms',
            'accounting_retention_years' => 7,
            'dpa_annex' => 'us',
        ],
        'other' => [
            'laws' => ['GDPR-equivalent baseline'],
            'authority' => [
                'name' => 'Local data protection authority',
                'url' => 'https://globalprivacyassembly.org',
            ],
            'request_deadline_days' => 30,
            'request_extension_days' => 60,
            'breach_notice_hours' => 72,
            'consent_model' => 'opt_in',
            'honors_gpc' => true,
            'requires_sale_opt_out' => false,
            'transfer_mechanism' => 'scc',
            'accounting_retention_years' => 8,
            'dpa_annex' => 'eu',
        ],
    ],

    'country_authorities' => [
        'HU' => [
            'name' => 'Nemzeti Adatvédelmi és Információszabadság Hatóság (NAIH)',
            'url' => 'https://naih.hu',
        ],
    ],
];
