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
    'models' => [
        'default' => env('AI_MODEL_PROFILE', 'fake'),
        'profiles' => [
            'fake' => ['driver' => 'fake'],
            'primary' => [
                'driver' => 'openai_compatible',
                'base_url' => env('AI_PRIMARY_BASE_URL'),
                'model' => env('AI_PRIMARY_MODEL'),
                'api_key' => env('AI_PRIMARY_API_KEY'),
                'timeout' => (int) env('AI_PRIMARY_TIMEOUT', 30),
                'connect_timeout' => (int) env('AI_PRIMARY_CONNECT_TIMEOUT', 5),
                'retries' => (int) env('AI_PRIMARY_RETRIES', 1),
                'json_mode' => (bool) env('AI_PRIMARY_JSON_MODE', false),
            ],
            'local' => [
                'driver' => 'openai_compatible',
                'base_url' => env('AI_LOCAL_BASE_URL'),
                'model' => env('AI_LOCAL_MODEL'),
                'api_key' => env('AI_LOCAL_API_KEY'),
                'timeout' => (int) env('AI_LOCAL_TIMEOUT', 60),
                'connect_timeout' => (int) env('AI_LOCAL_CONNECT_TIMEOUT', 5),
                'retries' => (int) env('AI_LOCAL_RETRIES', 1),
                'json_mode' => (bool) env('AI_LOCAL_JSON_MODE', false),
            ],
        ],
    ],
    'proposals' => [
        'ttl_hours' => (int) env('AI_PROPOSAL_TTL_HOURS', 24),
        'max_pending' => (int) env('AI_PROPOSAL_MAX_PENDING', 20),
        'retention_days' => (int) env('AI_PROPOSAL_RETENTION_DAYS', 90),
    ],
];
