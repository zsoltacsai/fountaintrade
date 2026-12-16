<?php

declare(strict_types=1);

return [
    'issuance_enabled' => filter_var(env('INVOICING_BILLINGO_ISSUANCE_ENABLED', false), FILTER_VALIDATE_BOOL),
    'installation_id' => env('INVOICING_BILLINGO_INSTALLATION_ID'),
];
