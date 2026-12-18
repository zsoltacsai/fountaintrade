<?php

declare(strict_types=1);

return [
    'performs' => [
        'document' => 'Produces the invoice as a PDF document with a sequential number.',
        'mandatory_fields' => 'Checks before issuing that seller, buyer, dates, items and VAT lines are filled in, and that a VAT registration number is present when VAT is charged.',
        'tenant_vat_rates' => 'Prints the VAT rate name and rate you enter on each line and totals the VAT per rate.',
    ],
    'does_not_perform' => [
        'reporting' => 'No report is made to HMRC and no Making Tax Digital submission is made.',
        'tax_calculation' => 'It does not determine whether VAT applies, at what rate, or whether you must be VAT-registered; you enter the rate yourself.',
        'tax_obligations' => 'Determining and fulfilling your tax obligations, including VAT returns, is your responsibility.',
    ],
    'notices' => [
        'confirmation_pending' => 'This profile follows business convention and has not been confirmed by a UK tax adviser or lawyer. Have the required VAT invoice content and wording confirmed before you rely on it for real invoices.',
    ],
];
