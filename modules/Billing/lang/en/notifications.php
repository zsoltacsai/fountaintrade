<?php

declare(strict_types=1);

return [
    'trial_started' => [
        'title' => 'Your 30-day trial has started',
        'body' => 'You can use the Business plan until :date. Pick a plan before then to keep full access.',
    ],
    'trial_ending' => [
        'title' => 'Your trial ends soon',
        'body' => 'The trial ends on :date. Choose a plan on the billing page to keep working.',
    ],
    'trial_expired' => [
        'title' => 'Your trial has ended',
        'body' => 'The workspace is read-only now. Choose a plan on the billing page to restore full access.',
    ],
    'comped_ending' => [
        'title' => 'Your free plan ends soon',
        'body' => 'The free plan ends on :date (in :days days or fewer).',
    ],
    'comped_expired' => [
        'title' => 'Your free plan has ended',
        'body' => 'The workspace is read-only now. Contact us or choose a plan to restore full access.',
    ],
    'grace_started' => [
        'title' => 'Your payment failed',
        'body' => 'You keep full access until :date. Update the payment to avoid the read-only mode.',
    ],
    'grace_reminder' => [
        'title' => 'Your payment is still missing',
        'body' => 'The workspace becomes read-only on :date unless the payment goes through.',
    ],
    'grace_expired' => [
        'title' => 'The workspace is read-only',
        'body' => 'The grace period has ended. Pay the open amount to restore full access.',
    ],
    'suspended' => [
        'title' => 'The workspace is read-only',
        'body' => 'The subscription has been suspended. You can still read and export your data.',
    ],
    'reactivated' => [
        'title' => 'Full access restored',
        'body' => 'The subscription is active again and the workspace is fully usable.',
    ],
    'payment_recovered' => [
        'title' => 'Payment received',
        'body' => 'Thank you, the subscription is active again.',
    ],
    'price_change' => [
        'title' => 'Price change from :date',
        'body' => 'The price of your :plan plan changes from :old to :new from :date, starting with the billing period that begins then. Until then nothing changes. If you do not want to continue at the new price, you can cancel your subscription free of charge at any time before :date under Billing.',
    ],
    'mail' => [
        'action' => 'Open billing',
    ],
];
