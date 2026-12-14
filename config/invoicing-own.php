<?php

declare(strict_types=1);

return [
    'issuance_enabled' => filter_var(env('INVOICING_OWN_ISSUANCE_ENABLED', false), FILTER_VALIDATE_BOOL),
];
