<?php

declare(strict_types=1);

return [
    'performs' => [
        'document' => 'Produces the invoice as a PDF document with a sequential number.',
        'mandatory_fields' => 'Checks before issuing that seller, buyer, dates, items and tax lines are filled in.',
        'tenant_tax_rates' => 'Prints the tax name and rate you enter on each line and totals the tax per rate.',
    ],
    'does_not_perform' => [
        'reporting' => 'No report is made to any tax authority.',
        'tax_calculation' => 'It does not determine whether tax applies or at what rate; you enter the rate yourself.',
        'tax_obligations' => 'Determining and fulfilling your tax obligations is your responsibility.',
    ],
    'notices' => [
        'confirmation_pending' => 'This profile follows business convention and has not been confirmed by a US tax adviser or lawyer. Have the required invoice content and tax wording confirmed before you rely on it for real invoices.',
    ],
];
