<?php

declare(strict_types=1);

return [
    'invitations' => [
        'ttl_days' => 7,
    ],
    'registration' => [
        'plans' => ['starter', 'business', 'premium'],
        'referral_flag' => 'billing.referrals',
        'backfill_plan' => 'business',
        'unverified_ttl_hours' => 12,
    ],
    'legal' => [
        'terms_version' => '2026-11-29',
        'privacy_version' => '2026-11-29',
    ],
];
