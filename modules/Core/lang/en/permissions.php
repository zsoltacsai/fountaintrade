<?php

declare(strict_types=1);

return [
    'groups' => [
        'core' => 'Workspace',
        'catalog' => 'Catalog',
        'customers' => 'Customers',
        'pos' => 'Point of sale',
        'cash-management' => 'Cash',
        'invoicing' => 'Invoicing',
        'purchasing' => 'Purchasing',
        'manufacturing' => 'Manufacturing',
        'channels' => 'Channels',
        'reports' => 'Reports',
        'inventory' => 'Inventory',
        'import' => 'Import',
        'billing' => 'Subscription',
        'ai' => 'AI assistant',
    ],
    'labels' => [
        'core' => [
            'members' => [
                'view' => 'View members and their roles',
                'manage' => 'Change member roles and remove members',
            ],
            'invitations' => [
                'manage' => 'Send and revoke invitations',
            ],
            'roles' => [
                'view' => 'View roles and their permissions',
                'manage' => 'Create, edit and delete custom roles',
            ],
            'audit' => [
                'view' => 'View the activity log',
            ],
            'privacy' => [
                'manage' => 'Handle data subject requests and the workspace data export and deletion',
            ],
            'settings' => [
                'view' => 'View workspace settings',
                'manage' => 'Change workspace settings',
            ],
        ],
        'catalog' => [
            'products' => [
                'view' => 'View products and categories',
                'manage' => 'Create, edit and delete products and categories',
            ],
        ],
        'customers' => [
            'view' => 'View customers',
            'manage' => 'Create, edit and delete customers',
        ],
        'pos' => [
            'sales' => [
                'view' => 'View sales and the checkout page',
                'sell' => 'Record sales at the checkout',
                'manual-line' => 'Add manual lines to a sale',
                'approve-manual-line' => 'Add manual lines when the workspace requires approval',
            ],
            'returns' => [
                'manage' => 'Record returns and voids',
            ],
            'closings' => [
                'view' => 'View daily closing reports',
                'manage' => 'Create and finish daily closings',
            ],
            'settings' => [
                'manage' => 'Change the point of sale settings',
            ],
            'devices' => [
                'manage' => 'Pair offline devices and resolve sync conflicts',
            ],
        ],
        'cash-management' => [
            'view' => 'View cash registers and cash movements',
            'manage' => 'Open and close cash sessions and record cash movements',
            'registers' => [
                'manage' => 'Create cash registers',
            ],
            'close' => [
                'approve-difference' => 'Close a cash session with a difference without a written justification',
            ],
        ],
        'invoicing' => [
            'invoices' => [
                'view' => 'View invoices',
                'manage' => 'Create, edit and delete draft invoices',
                'issue' => 'Issue invoices, and issue modification and storno documents',
                'send' => 'Send issued invoices to the buyer by e-mail',
            ],
            'tax-reporting' => [
                'view' => 'View the tax authority reporting status and messages',
            ],
            'own' => [
                'manage' => 'Activate and configure the own invoicer',
            ],
            'nav-credentials' => [
                'manage' => 'Manage the tax authority technical user credentials',
            ],
            'incoming-invoices' => [
                'view' => 'View the invoices issued to the tenant that were fetched from the tax authority',
                'sync' => 'Start the fetching of the incoming invoices from the tax authority',
            ],
        ],
        'purchasing' => [
            'view' => 'View suppliers and goods receipts',
            'manage' => 'Manage suppliers and record goods receipts',
            'receipts' => [
                'reverse' => 'Reverse a goods receipt with a reason',
            ],
            'orders' => [
                'close' => 'Close a partially received purchase order with a shortfall',
            ],
        ],
        'channels' => [
            'connections' => [
                'view' => 'View connections and their state',
                'manage' => 'Create, pair, re-pair and revoke connections, rotate secrets and take a connection live',
            ],
            'settings' => [
                'manage' => 'Change the locations, stock reserve, source of truth and imported order states, and pause a connection',
            ],
            'links' => [
                'manage' => 'Link and exclude products and run the matching wizard',
            ],
            'sync' => [
                'view' => 'View the sync monitor, runs and failed items',
                'manage' => 'Retry failed items and start a manual sync or reconciliation',
            ],
            'orders' => [
                'view' => 'View and export channel orders',
                'approve' => 'Approve and reject channel orders',
                'documents' => 'Link the buyer of an approved order to a customer and create an invoice draft from it',
            ],
        ],
        'manufacturing' => [
            'boms' => [
                'view' => 'View bills of materials',
                'manage' => 'Create, edit, activate and archive bills of materials',
            ],
            'orders' => [
                'view' => 'View production orders, completions, shortages and reports',
                'manage' => 'Create, release, cancel and close production orders, reverse completions and assemble',
                'complete' => 'Record a completion on a production order',
            ],
            'costs' => [
                'view' => 'View cost and unit cost data',
            ],
            'settings' => [
                'manage' => 'Change the manufacturing settings',
            ],
        ],
        'reports' => [
            'view' => 'View reports',
            'export' => 'Export reports to CSV',
        ],
        'inventory' => [
            'locations' => [
                'view' => 'View locations',
                'manage' => 'Create, edit and delete locations',
            ],
            'stock' => [
                'view' => 'View stock levels and movements',
                'manage' => 'Record stock movements and corrections',
            ],
        ],
        'ai' => [
            'assistant' => [
                'use' => 'Use the built-in AI assistant',
            ],
            'tokens' => [
                'manage' => 'Create and revoke your own access tokens',
            ],
            'actions' => [
                'approve' => 'Approve or reject actions proposed by the assistant',
            ],
            'usage' => [
                'view' => 'View AI usage, cost and the tool call log',
            ],
            'settings' => [
                'manage' => 'Set the enabled scopes and tools and revoke other members\' tokens',
            ],
        ],
        'billing' => [
            'subscription' => [
                'view' => 'View the workspace subscription',
                'manage' => 'Redeem codes and manage the subscription',
            ],
        ],
        'import' => [
            'view' => 'View import runs and their status',
            'run' => 'Upload files, map columns, preview, start and cancel imports and download the error report',
            'undo' => 'Revert a finished import within the undo window',
        ],
    ],
];
