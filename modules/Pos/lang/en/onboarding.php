<?php

declare(strict_types=1);

return [
    'receipt' => [
        'title' => 'Slip or receipt',
        'description' => 'What the document shown and printed after a sale is called. This only changes the name, not the content or the numbering, and it does not switch anything on towards the tax authority. You can change it later in the POS settings.',
        'legend' => 'What should the document be called?',
        'kinds' => [
            'slip' => [
                'label' => 'Slip',
                'help' => 'How it works now: the document shows “slip” after a sale.',
            ],
            'receipt' => [
                'label' => 'Receipt',
                'help' => 'The document shows “receipt”.',
            ],
        ],
        'note' => 'The law asks for content requirements behind the name “receipt”. Check with your accountant before choosing it.',
    ],
];
