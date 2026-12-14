<?php

declare(strict_types=1);

return [
    'issuance_enabled' => filter_var(env('INVOICING_OWN_ISSUANCE_ENABLED', false), FILTER_VALIDATE_BOOL),
    'numbering_confirmed' => filter_var(env('INVOICING_OWN_NUMBERING_CONFIRMED', false), FILTER_VALIDATE_BOOL),
    'approved_declarations_versions' => array_values(array_filter(array_map('trim', explode(',', (string) env('INVOICING_OWN_APPROVED_DECLARATIONS_VERSIONS', ''))), static fn (string $version): bool => $version !== '')),
];
