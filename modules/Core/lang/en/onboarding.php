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
    'page' => [
        'title' => 'First-time setup',
        'description' => 'A few steps to set up your workspace. You can skip any step and do it later in the settings.',
        'progress' => ':done of :total steps done',
        'steps_label' => 'Setup steps',
        'saved' => 'The step has been saved.',
        'dismissed' => 'The setup guide is closed. You can still find everything you skipped in the settings.',
        'next' => 'Next',
        'skip' => 'Skip',
        'save' => 'Save',
        'save_next' => 'Save and continue',
        'open_settings' => 'Open in settings',
        'read_only' => 'You cannot change this step with your permissions. Ask the workspace owner.',
        'external_step' => 'You can complete this step on the settings page.',
        'dismiss' => 'Close the guide',
        'status' => [
            'pending' => 'To do',
            'completed' => 'Done',
            'skipped' => 'Skipped',
        ],
        'done' => [
            'title' => 'All steps are done',
            'description' => 'You can review and change the settings at any time.',
            'dashboard' => 'Go to the dashboard',
        ],
        'closed' => [
            'title' => 'The guide is closed',
            'description' => 'The state of the steps is kept, so you can continue where you left off.',
            'reopen' => 'Reopen',
        ],
        'empty' => [
            'title' => 'No steps to complete',
            'description' => 'There is no guided setup step for this workspace right now.',
        ],
        'company' => [
            'short_name' => 'Short name',
            'contact_name' => 'Contact person',
            'contact_email' => 'Contact email address',
            'contact_phone' => 'Contact phone number',
            'invoice_notification_email' => 'Invoice notification email address',
            'payment_method' => 'Default payment method',
            'payment_terms' => 'Payment term (days)',
        ],
        'region' => [
            'timezone' => 'Time zone',
            'default_country' => 'Default country',
            'default_country_inherit' => 'The company country',
            'company_country' => 'Company country: :country',
            'currency' => 'Currency: :currency. Avoid changing the currency later, as it affects existing data.',
        ],
    ],
    'card' => [
        'title' => 'Finish setting up',
        'description' => ':remaining steps left, :done of :total done.',
        'continue' => 'Continue',
        'dismiss' => 'Hide',
    ],
];
