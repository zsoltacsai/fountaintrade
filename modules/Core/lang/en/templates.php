<?php

declare(strict_types=1);

return [
    'title' => 'Privacy templates',
    'description' => 'Ready-to-fill documents for your own customers and records, completed with your company details and the rules of your country.',
    'draft_notice' => 'Draft: these templates are not legal advice and are not binding until a lawyer has approved them. Check every sentence against how your business really handles data before you use them.',
    'untranslated_notice' => 'This text is shown in its original language.',
    'items' => [
        'customer_privacy_notice' => 'The notice your customers read when you collect their data (shop, invoices, loyalty).',
        'processing_record' => 'The record of processing activities that Article 30 GDPR asks a controller to keep.',
        'request_responses' => 'Letters for acknowledging, answering, extending and refusing data subject requests.',
    ],
    'actions' => [
        'download' => 'Download',
        'preview' => 'Preview',
        'response' => 'Response letters',
    ],
    'download' => [
        'draft_line' => 'Draft: this template is not legal advice and is not binding until a lawyer has approved it.',
    ],
    'deadline' => [
        'within' => 'within :days days',
        'extension' => 'a further :days days',
    ],
    'consent' => [
        'opt_in' => 'Analytics and marketing cookies are used only after the visitor has given prior consent (opt-in).',
        'opt_out' => 'Analytics and marketing cookies may be used until the visitor opts out, and a way to opt out of "sale and sharing" is provided; the Global Privacy Control signal is honored.',
    ],
    'breach' => [
        'none' => 'within the deadline set by the applicable state law',
        'hours' => 'within :hours hours',
    ],
    'retention' => [
        'unverified' => '(The accounting retention period for your country has not yet been confirmed by an accountant; check it before relying on it.)',
    ],
    'rights' => [
        'eu' => 'You have the right to request access to your personal data, rectification, erasure, restriction of processing and data portability, to object to the processing, and to withdraw your consent at any time without affecting the lawfulness of the processing before the withdrawal (Articles 15–22 and 7(3) GDPR).',
        'uk' => 'You have the right to request access to your personal data, rectification, erasure, restriction of processing and data portability, to object to the processing, and to withdraw your consent at any time (UK GDPR).',
        'us' => 'Depending on your state of residence you may have the right to know what personal information we collect and how we use it, to access and correct it, to delete it, to opt out of the sale or sharing of your personal information, and not to be treated less favorably for exercising these rights.',
        'other' => 'You may ask us what personal data we hold about you, to correct it, to delete it where we are not required to keep it, and to stop using it for purposes you object to. Local law may give you additional rights.',
    ],
    'bases' => [
        'gdpr' => 'We rely on the following legal bases: performance of a contract with you, compliance with a legal obligation (for example accounting rules), our legitimate interests that are not overridden by your rights, and your consent where we ask for it.',
        'us' => 'We collect and use personal information to provide the goods and services you ask for, to meet legal obligations such as tax and accounting rules, to prevent fraud and, where you agree, for marketing.',
        'other' => 'We process personal data to perform our contract with you, to meet legal obligations (for example accounting rules), for our legitimate business interests and, where we ask for it, with your consent.',
    ],
    'transfers' => [
        'scc' => 'If personal data is transferred outside the European Economic Area, we rely on an adequacy decision of the European Commission or on standard contractual clauses.',
        'uk_addendum' => 'If personal data is transferred outside the United Kingdom, we rely on adequacy regulations or on the UK International Data Transfer Addendum to the standard contractual clauses.',
        'contractual_terms' => 'Our service providers may only use personal data to provide their service to us, under written contract terms.',
    ],
];
