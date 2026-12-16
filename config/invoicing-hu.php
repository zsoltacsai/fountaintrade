<?php

declare(strict_types=1);

return [
    'profile_enabled' => filter_var(env('INVOICING_HU_PROFILE_ENABLED', false), FILTER_VALIDATE_BOOL),
];
