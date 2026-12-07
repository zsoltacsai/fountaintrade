<?php

declare(strict_types=1);

return [
    'redeem' => [
        'title' => 'Redeem a code',
        'description' => 'If you received an invitation or Friend code, redeem it here. A code can be used once.',
        'label' => 'Code',
        'placeholder' => 'ABCD-EFGH-JKMN-PQRS',
        'submit' => 'Redeem',
    ],
    'errors' => [
        'rejected' => 'This code cannot be redeemed.',
    ],
    'admin' => [
        'title' => 'Coupons and Friend codes',
        'description' => 'Create and revoke codes that grant a plan. The raw code is shown once, right after it is created.',
        'nav' => 'Coupons',
        'back' => 'Back to subscriptions',
        'friend' => [
            'title' => 'Friend registration enabled',
            'description' => 'While off, new codes cannot be redeemed; workspaces that already received the plan keep it.',
            'on' => 'On',
            'off' => 'Off',
            'enable' => 'Turn on',
            'disable' => 'Turn off',
        ],
        'columns' => [
            'name' => 'Name',
            'plan' => 'Plan',
            'issued_to' => 'Issued to',
            'codes' => 'Codes (redeemed / total)',
            'expires' => 'Redeemable until',
            'status' => 'Status',
        ],
        'status' => [
            'active' => 'Active',
            'inactive' => 'Revoked',
        ],
        'code_status' => [
            'available' => 'Available',
            'redeemed' => 'Redeemed',
            'revoked' => 'Revoked',
        ],
        'new' => [
            'title' => 'New coupon batch',
            'name' => 'Label',
            'plan' => 'Plan',
            'months' => 'Free months (empty: no end)',
            'expires_at' => 'Redeemable until (optional)',
            'issued_to' => 'Issued to (optional)',
            'countries' => 'Country codes, comma separated (optional)',
            'count' => 'Number of codes',
            'reason' => 'Reason (recorded in the audit log)',
            'submit' => 'Create codes',
        ],
        'show' => [
            'codes' => 'Codes',
            'hint' => 'Last 4 characters',
            'tenant' => 'Workspace',
            'redeemed_at' => 'Redeemed at',
            'revoke' => 'Revoke',
            'deactivate' => 'Revoke coupon',
            'reason' => 'Reason',
            'unlimited' => 'no end',
            'months' => ':months months',
            'empty' => 'There is no coupon yet.',
        ],
        'created' => [
            'title' => 'The new codes',
            'warning' => 'These codes are only visible now. Save them; later only their last 4 characters are available.',
            'download' => 'Download as CSV',
        ],
    ],
];
