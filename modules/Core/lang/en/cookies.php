<?php

declare(strict_types=1);

return [
    'table' => [
        'name' => 'Cookie',
        'category' => 'Category',
        'purpose' => 'Purpose',
        'provider' => 'Provider',
        'lifetime' => 'Lifetime',
    ],
    'categories' => [
        'necessary' => 'Strictly necessary',
        'analytics' => 'Analytics',
        'marketing' => 'Marketing',
    ],
    'providers' => [
        'first_party' => 'Vendolum (first party)',
    ],
    'purposes' => [
        'session' => 'Identifies the signed-in session.',
        'xsrf' => 'Protects requests against forgery.',
        'visitor' => 'Identifies the cookie preference record, to prove consent.',
        'consent' => "Remembers the visitor's cookie choice (which categories were allowed).",
        'appearance' => 'Remembers the requested display mode (light, dark or system).',
        'sidebar' => 'Remembers the requested state of the side menu (open or closed).',
    ],
    'lifetimes' => [
        'session' => 'Session',
        'year' => '1 year',
        'week' => '7 days',
    ],
];
