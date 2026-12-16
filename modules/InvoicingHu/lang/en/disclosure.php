<?php

declare(strict_types=1);

return [
    'performs' => [
        'scope_check' => 'Checks before issuing that the invoice is within the first-release scope (domestic buyer, HUF, 27%, 18%, 5% and exempt small-business seller).',
        'mandatory_content' => 'Checks that the mandatory content under section 169 of the VAT Act is present.',
        'legal_texts' => 'Prints the mandatory legal texts on the invoice.',
    ],
    'does_not_perform' => [
        'reporting' => 'It does not report to the NAV yet.',
        'out_of_scope' => 'It rejects out-of-scope transactions (foreign buyer, export, reverse charge, advance, cash accounting and so on) instead of guessing.',
        'accounting_advice' => 'It gives no tax or accounting advice; the issuer is responsible for the content of the invoice.',
    ],
];
