<?php

declare(strict_types=1);

return [
    'version' => env('FT_VERSION', 'dev'),

    'status_dir' => env('UPDATES_STATUS_DIR', '/var/lib/fountaintrade/status'),

    'inbox_dir' => env('UPDATES_INBOX_DIR', '/var/lib/fountaintrade/requests/inbox'),

    'signing_key' => env('UPDATE_REQUEST_SIGNING_KEY'),

    'request_ttl' => (int) env('UPDATE_REQUEST_TTL', 300),

    'pending_ttl' => (int) env('UPDATE_PENDING_TTL', 3600),

    'agent_stale_after' => (int) env('UPDATE_AGENT_STALE_AFTER', 120),

    'notify_statuses' => ['failed', 'rolled_back', 'rollback_failed', 'refused'],
];
