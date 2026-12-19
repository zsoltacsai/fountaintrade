<?php

declare(strict_types=1);

return [
    'nav' => 'AI actions',
    'actions' => [
        'title' => 'AI action proposals',
        'description' => 'The assistant can only propose changes. Nothing happens until you approve it here.',
        'pending' => 'Waiting for your decision',
        'recent' => 'Recent decisions',
        'empty' => 'No proposal is waiting for your decision.',
        'recent_empty' => 'No earlier proposal.',
        'proposed_at' => 'Proposed',
        'expires_at' => 'Expires',
        'decided_at' => 'Decided',
        'approve' => 'Approve',
        'reject' => 'Reject',
        'confirm_approve' => 'Approve this change? It is applied right away.',
        'confirm_reject' => 'Reject this proposal?',
        'preview_note' => 'The preview is calculated by the server from the stored parameters.',
        'types' => [
            'stock_adjustment' => 'Stock correction',
        ],
        'fields' => [
            'product_name' => 'Product',
            'product_sku' => 'SKU',
            'location_name' => 'Location',
            'current_quantity' => 'Current stock',
            'change' => 'Change',
            'resulting_quantity' => 'Stock after the change',
        ],
        'status' => [
            'pending' => 'Pending',
            'executed' => 'Approved and applied',
            'rejected' => 'Rejected',
            'expired' => 'Expired',
            'failed' => 'Could not be applied',
        ],
        'errors' => [
            'failed' => 'The proposal could not be processed.',
            'not_found' => 'This proposal does not exist or is not yours.',
            'not_pending' => 'This proposal has already been decided.',
            'expired' => 'This proposal has expired. Ask for a new one.',
            'feature_disabled' => 'Action proposals are not enabled.',
            'module_not_entitled' => 'Your plan does not include this action.',
            'permission_denied' => 'You no longer have the permission needed for this action.',
            'stock_insufficient' => 'The stock changed and the correction would make it negative. Nothing was changed.',
            'location_inactive' => 'The location is no longer active. Nothing was changed.',
            'product_missing' => 'The product no longer exists. Nothing was changed.',
            'movement_invalid' => 'The stock movement is not valid. Nothing was changed.',
            'state_changed' => 'The data changed since the proposal. Nothing was changed.',
            'unknown_action' => 'This kind of proposal is not supported.',
        ],
    ],
    'notifications' => [
        'proposal_created' => [
            'title' => 'The assistant proposed a change',
            'body' => 'A proposal is waiting for your approval. Nothing changes until you decide.',
        ],
    ],
];
