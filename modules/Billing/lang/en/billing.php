<?php

declare(strict_types=1);

return [
    'nav' => 'Subscription',
    'status' => [
        'active' => 'Active',
        'canceled' => 'Canceled',
        'none' => 'No subscription',
    ],
    'mode' => [
        'comped' => 'Complimentary',
    ],
    'overview' => [
        'title' => 'Subscription',
        'description' => 'The plan your workspace is on.',
        'none_title' => 'No subscription yet',
        'none_description' => 'Your workspace has no subscription. Contact us to get started.',
        'plan' => 'Plan',
        'status' => 'Status',
        'mode' => 'Billing',
        'comped_until' => 'Complimentary until',
        'canceled_at' => 'Canceled on',
    ],
    'admin' => [
        'nav' => 'Subscriptions',
        'title' => 'Subscriptions',
        'description' => 'Plan assignments and the subscription state of every workspace.',
        'subscription' => 'Subscription',
        'reason' => 'Reason (recorded in the audit log)',
        'columns' => [
            'subscription' => 'Subscription',
            'plan' => 'Plan',
            'comped_until' => 'Complimentary until',
            'entitlement' => 'Entitlement',
        ],
        'drift' => [
            'badge' => 'Out of sync',
            'title' => 'Entitlement check',
            'none' => 'The workspace entitlement matches the subscription.',
            'description' => 'The workspace entitlement differs from what the subscription expects. Saving the assignment again brings them back in line.',
            'expected' => 'Expected',
            'actual' => 'Current',
        ],
        'grant' => [
            'title' => 'Assign a complimentary plan',
            'plan' => 'Plan',
            'until' => 'Valid until (optional)',
            'submit' => 'Assign plan',
        ],
        'cancel' => [
            'title' => 'Cancel the subscription',
            'description' => 'Ends the subscription immediately. The workspace keeps its current plan until read-only mode is introduced.',
            'submit' => 'Cancel subscription',
        ],
        'timeline' => [
            'title' => 'History',
            'granted' => 'Plan assigned',
            'canceled' => 'Subscription canceled',
            'empty' => 'Nothing recorded yet.',
        ],
        'errors' => [
            'invalid_transition' => 'This change is not possible in the current subscription state.',
            'unknown_plan' => 'This plan could not be found.',
        ],
    ],
];
