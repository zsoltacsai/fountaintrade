<?php

declare(strict_types=1);

return [
    'limits' => [
        'user_per_minute' => (int) env('AI_TOOL_LIMIT_USER_PER_MINUTE', 60),
        'key_per_minute' => (int) env('AI_TOOL_LIMIT_KEY_PER_MINUTE', 60),
        'tenant_per_minute' => (int) env('AI_TOOL_LIMIT_TENANT_PER_MINUTE', 120),
    ],
    'calls' => [
        'retention_days' => (int) env('AI_TOOL_CALL_RETENTION_DAYS', 180),
    ],
    'proposals' => [
        'ttl_hours' => (int) env('AI_PROPOSAL_TTL_HOURS', 24),
        'max_pending' => (int) env('AI_PROPOSAL_MAX_PENDING', 20),
        'retention_days' => (int) env('AI_PROPOSAL_RETENTION_DAYS', 90),
    ],
];
