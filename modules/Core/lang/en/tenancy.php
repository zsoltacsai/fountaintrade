<?php

declare(strict_types=1);

return [
    'select' => [
        'title' => 'Choose a workspace',
        'description' => 'You are a member of several workspaces. Choose the one you want to work in.',
        'current' => 'Current',
        'last_used' => 'Last used',
        'open' => 'Open',
    ],
    'empty' => [
        'title' => 'No workspace yet',
        'description' => 'You are not a member of any workspace yet. If you received an invitation, open the link in the email to join.',
    ],
    'switcher' => [
        'label' => 'Workspace',
        'switch' => 'Switch workspace',
        'all' => 'All workspaces',
        'none' => 'No workspace selected',
    ],
    'switched' => 'You are now working in :name.',
    'selection_required' => 'Choose a workspace to continue.',
    'selection_lost' => 'You no longer have access to the workspace you selected earlier.',
    'switched_elsewhere' => 'You switched workspace in another tab, so this page was reloaded. Your last action was not saved.',
    'read_only' => 'This workspace is read-only. Open the billing page to restore full access.',
];
