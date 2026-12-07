<?php

declare(strict_types=1);

return [
    'title' => 'Privacy regime',
    'description' => 'A summary of the data protection rules that apply to this workspace by its country.',
    'draft_notice' => 'Draft: this summary is an informational template and is not legal advice until a lawyer has approved it.',
    'retention_unverified' => 'The accounting retention period for this country has not yet been confirmed by an accountant.',
    'state_law_unverified' => 'The state law is shown as a draft: it has not yet been confirmed by a lawyer.',
    'basis' => [
        'country' => 'Country',
        'state' => 'State',
        'laws' => 'Governing rules',
        'state_law' => 'State privacy law',
        'authority' => 'Supervisory authority',
    ],
    'duties' => [
        'title' => 'Deadlines and duties',
        'requests' => 'Responding to data subject requests',
        'requests_value' => ':days, extendable by a further :extension where justified.',
        'breach' => 'Reporting a personal data breach to the authority',
        'breach_value' => 'within :hours',
        'breach_none' => 'Varies by state.',
        'retention' => 'Retention of accounting records',
        'retention_value' => ':years',
    ],
    'consent' => [
        'title' => 'Cookies and tracking',
        'opt_in' => 'Consent-based (opt-in): analytics and marketing cookies only with prior consent.',
        'opt_out' => 'Opt-out based: a separate way to opt out of "sale and sharing" is required.',
        'gpc' => 'The Global Privacy Control signal is honored.',
        'sale_opt_out' => 'A "Do not sell or share my personal information" option is required.',
    ],
    'transfers' => [
        'title' => 'Transfers and the data processing agreement',
        'scc' => 'Transfers outside the EEA rely on standard contractual clauses (SCC).',
        'uk_addendum' => 'Transfers involving the United Kingdom rely on the UK Addendum.',
        'contractual_terms' => 'Service provider contract terms.',
        'annex' => 'Annex of the data processing agreement: :annex',
    ],
    'regimes' => [
        'eu' => [
            'name' => 'European Union and EEA (GDPR)',
            'summary' => 'The workspace falls under the GDPR: you are the controller and the platform is the processor.',
        ],
        'uk' => [
            'name' => 'United Kingdom (UK GDPR)',
            'summary' => 'The workspace is subject to the UK GDPR and the Data Protection Act 2018; the supervisory authority is the ICO.',
        ],
        'us' => [
            'name' => 'United States (state laws)',
            'summary' => 'There is no general federal privacy law; state laws (for example California) differ by state.',
        ],
        'other' => [
            'name' => 'Other country',
            'summary' => 'There is no dedicated profile for this country; we apply strict GDPR-like baseline rules, subject to local review.',
        ],
    ],
];
