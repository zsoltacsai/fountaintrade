<?php

declare(strict_types=1);

return [
    'mode' => [
        'title' => 'Invoicing',
        'description' => 'How would you like to invoice? You only choose the mode here, and give the details, such as access, in the invoicing settings.',
        'legend' => 'How do you want to invoice?',
        'options' => [
            'none' => [
                'label' => 'I am not invoicing yet',
                'help' => 'You can skip this and set it up at any time.',
            ],
            'external' => [
                'label' => 'An external invoicing provider',
                'help' => 'Connect the invoicing provider you already use. After saving we take you to its settings page.',
            ],
            'own' => [
                'label' => 'The built-in invoicer',
                'help' => 'The Vendolum invoicer. You confirm the activation on the settings page.',
            ],
        ],
    ],
];
