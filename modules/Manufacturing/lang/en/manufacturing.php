<?php

declare(strict_types=1);

return [
    'nav' => 'Manufacturing',
    'title' => 'Manufacturing',
    'description' => 'Bills of materials, production orders and assembly.',
    'overview' => [
        'mode' => 'Working mode',
        'settings_link' => 'Manufacturing settings',
        'help_link' => 'Manufacturing help',
        'coming' => 'Bills of materials and production orders arrive in the next releases and appear here once they are switched on for your workspace.',
    ],
    'settings' => [
        'title' => 'Manufacturing settings',
        'description' => 'How manufacturing works in this workspace.',
        'saved' => 'Manufacturing settings saved.',
        'mode' => 'Working mode',
        'modes' => [
            'simple' => 'Simple assembly',
            'full' => 'Full production',
        ],
        'default_location' => 'Default location',
        'no_location' => 'No default location',
        'over_completion' => 'Over-completion tolerance (basis points)',
        'labor_rate' => 'Labor rate per hour (minor currency units)',
        'overhead_rate' => 'Overhead rate per hour (minor currency units)',
        'rate_hint' => 'Whole minor currency units, for example forints. Used for the estimated cost on completions.',
        'over_completion_hint' => 'How far above the planned quantity a completion may go. 100 basis points are 1%. The default 0 allows no over-completion.',
        'allow_negative_stock' => 'Allow completions to take component stock below zero',
        'allow_negative_stock_hint' => 'Off by default. When on, a completion with missing components books the stock negative instead of refusing it.',
        'save' => 'Save settings',
        'errors' => [
            'location' => 'Choose an active location.',
        ],
    ],
    'help' => [
        'title' => 'Manufacturing help',
        'intro' => 'Manufacturing turns components into finished goods: the stock of the components goes down and the stock of the finished product goes up in one step.',
        'modes' => 'Simple assembly is a one-form flow for businesses that put products together from stocked parts. Full production adds production orders with states, a shortage list and later operations and quality control. Switching the mode never deletes data.',
        'settings' => 'Only the owner can change the settings: the working mode, the default location and the over-completion tolerance, which is 0 by default.',
        'permissions' => 'Managers can read and manage bills of materials and production orders. Accountants can read orders and cost data.',
        'reports' => 'Reports show completions, yield and scrap, component consumption, open orders, costs (with the cost permission and the costing feature) and lot tracing. Every report can be exported as CSV. Costs are estimates based on catalogue prices.',
    ],
];
