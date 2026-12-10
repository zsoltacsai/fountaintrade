<?php

declare(strict_types=1);

return [

    'window' => (int) env('TWO_FACTOR_WINDOW', 1),

    'required_roles' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('TWO_FACTOR_REQUIRED_ROLES', 'owner')),
    ))),

    'lockout' => [
        'max_attempts' => (int) env('TWO_FACTOR_LOCKOUT_ATTEMPTS', 10),
        'decay_seconds' => (int) env('TWO_FACTOR_LOCKOUT_SECONDS', 900),
    ],

    'secret_length' => 32,

    'recovery_codes' => 8,

];
