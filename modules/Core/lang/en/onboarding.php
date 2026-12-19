<?php

declare(strict_types=1);

return [
    'errors' => [
        'unavailable' => 'The setup wizard is not available.',
        'unknown_step' => 'This setup step does not exist.',
    ],
    'steps' => [
        'company' => [
            'title' => 'Company details',
            'description' => 'Who we contact and how your documents default to being paid. You can change these later in the workspace settings.',
        ],
        'region' => [
            'title' => 'Country and time zone',
            'description' => 'The country new addresses start with and the time zone of your workspace. You can change both later in the settings.',
        ],
    ],
];
