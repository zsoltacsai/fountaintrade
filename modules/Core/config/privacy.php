<?php

declare(strict_types=1);

return [
    'policy_version' => '2026-11',
    'visitor_cookie' => 'vendolum_visitor',
    'visitor_cookie_lifetime_days' => 365,
    'consent_cookie' => 'vendolum_consent',
    'consent_retention_days' => 730,
    'export_disk' => null,
    'cookies' => [
        [
            'name_config' => 'session.cookie',
            'category' => 'necessary',
            'purpose' => 'session',
            'provider' => 'first_party',
            'lifetime' => 'session',
        ],
        [
            'name' => 'XSRF-TOKEN',
            'category' => 'necessary',
            'purpose' => 'xsrf',
            'provider' => 'first_party',
            'lifetime' => 'session',
        ],
        [
            'name_config' => 'core_privacy.visitor_cookie',
            'category' => 'necessary',
            'purpose' => 'visitor',
            'provider' => 'first_party',
            'lifetime' => 'year',
        ],
        [
            'name_config' => 'core_privacy.consent_cookie',
            'category' => 'necessary',
            'purpose' => 'consent',
            'provider' => 'first_party',
            'lifetime' => 'year',
        ],
        [
            'name' => 'appearance',
            'category' => 'necessary',
            'purpose' => 'appearance',
            'provider' => 'first_party',
            'lifetime' => 'year',
        ],
        [
            'name' => 'sidebar_state',
            'category' => 'necessary',
            'purpose' => 'sidebar',
            'provider' => 'first_party',
            'lifetime' => 'week',
        ],
    ],
];
