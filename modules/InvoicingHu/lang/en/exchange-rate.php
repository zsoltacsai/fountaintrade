<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Exchange rate declaration',
        'description' => 'On a foreign-currency invoice the VAT amount in forints is calculated from the exchange rate source you name (Hungarian VAT Act s. 80/A). Record here which source you apply.',
        'current' => 'Recorded exchange rate source',
        'none' => 'No declaration is recorded yet; foreign-currency invoices cannot be created until then.',
        'declared_at' => 'Recorded: :date',
        'notified_on' => 'Notification date: :date',
        'locked' => 'An official rate source cannot be changed or revoked until the end of the year following the notification (:date).',
        'currencies' => 'Enabled currencies: :currencies',
        'basis' => 'Rate source',
        'basis_options' => [
            'mnb' => 'MNB official rate',
            'ecb' => 'ECB rate (converted to forints)',
            'manual' => 'Manual rate per invoice',
        ],
        'basis_hints' => [
            'mnb' => 'The system downloads the official MNB rate daily; the invoice carries the last rate published up to the fulfilment date.',
            'ecb' => 'The forint rate is derived from the European Central Bank euro reference rate; the invoice carries the last rate published up to the fulfilment date.',
            'manual' => 'On every invoice you enter the rate and name its source. This source does not lock the declaration.',
        ],
        'notified_on_label' => 'Date of the notification to the tax authority',
        'declaration' => 'I declare that I notified the tax authority of this rate source as required and apply it on my invoices.',
        'submit' => 'Save declaration',
        'revoke' => 'Revoke declaration',
        'locked_basis' => 'While the declaration is locked only the same rate source can be chosen; the notification date can be updated.',
        'back' => 'Back to invoices',
    ],
    'declared' => 'The exchange rate declaration was saved.',
    'revoked' => 'The exchange rate declaration was revoked.',
    'errors' => [
        'notification_required' => 'For an official rate source enter a notification date that is not in the future.',
        'basis_locked' => 'An official rate source cannot be changed or revoked until the end of the year following the notification.',
        'not_declared' => 'There is no declaration to revoke.',
    ],
];
