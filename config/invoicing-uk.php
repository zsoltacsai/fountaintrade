<?php

declare(strict_types=1);

return [
    'profile_enabled' => filter_var(env('INVOICING_UK_PROFILE_ENABLED', false), FILTER_VALIDATE_BOOL),
];
