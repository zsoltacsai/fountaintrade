<?php

declare(strict_types=1);

return [
    'admin' => [
        'title' => 'Payments',
        'description' => 'Payment provider status, the webhook log and the comparison of the provider state with the local subscriptions.',
        'nav' => 'Payments',
        'back' => 'Back to subscriptions',
        'provider' => 'Provider',
        'mode' => 'Mode',
        'mode_test' => 'Test mode: no real payment is made.',
        'mode_live' => 'Live mode',
        'unavailable' => 'The configured payment provider is not available in this environment.',
        'secret_missing' => 'No webhook secret is configured: every incoming webhook is rejected.',
        'checkout_off' => 'The billing.checkout flag is off: the webhook endpoint answers 404.',
        'counts' => 'Webhook events',
        'status' => [
            'received' => 'Received',
            'processed' => 'Processed',
            'ignored' => 'Ignored',
            'failed' => 'Failed',
        ],
        'all' => 'All',
        'log' => 'Webhook log',
        'empty' => 'No webhook events yet.',
        'column_received' => 'Received',
        'column_type' => 'Type',
        'column_status' => 'Status',
        'column_attempts' => 'Attempts',
        'column_code' => 'Code',
        'column_action' => 'Action',
        'reason' => 'Reason (required)',
        'reprocess' => 'Reprocess',
        'drift' => 'Provider and local state differ',
        'drift_none' => 'No differences were found at the last comparison.',
        'drift_tenant' => 'Workspace',
        'drift_provider' => 'Provider state',
        'drift_code' => 'Difference',
        'drift_checked' => 'Checked',
        'drift_note' => 'Differences are only reported, never fixed automatically.',
    ],
];
