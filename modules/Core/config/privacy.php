<?php

declare(strict_types=1);

return [
    'policy_version' => '2026-11',
    'visitor_cookie' => 'vendolum_visitor',
    'visitor_cookie_lifetime_days' => 365,
    'consent_cookie' => 'vendolum_consent',
    'consent_retention_days' => 730,
    'cookies' => [
        [
            'name_config' => 'session.cookie',
            'category' => 'necessary',
            'purpose' => 'session',
            'lifetime' => 'session',
        ],
        [
            'name' => 'XSRF-TOKEN',
            'category' => 'necessary',
            'purpose' => 'xsrf',
            'lifetime' => 'session',
        ],
        [
            'name_config' => 'core_privacy.visitor_cookie',
            'category' => 'necessary',
            'purpose' => 'visitor',
            'lifetime' => 'year',
        ],
        [
            'name_config' => 'core_privacy.consent_cookie',
            'category' => 'necessary',
            'purpose' => 'consent',
            'lifetime' => 'year',
        ],
        [
            'name' => 'appearance',
            'category' => 'necessary',
            'purpose' => 'appearance',
            'lifetime' => 'year',
        ],
        [
            'name' => 'sidebar_state',
            'category' => 'necessary',
            'purpose' => 'sidebar',
            'lifetime' => 'week',
        ],
    ],
];
