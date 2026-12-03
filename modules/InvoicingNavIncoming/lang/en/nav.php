<?php

declare(strict_types=1);

return [
    'settings_link' => 'NAV Online Invoice settings',
    'title' => 'NAV Online Invoice access',
    'description' => 'The technical user is encrypted and stored per workspace. The connection check calls only the NAV sandbox.',
    'sandbox_title' => 'Sandbox connection',
    'sandbox_description' => 'The check sends a tokenExchange request. It does not create or submit an invoice.',
    'configured' => 'Access is configured.',
    'not_configured' => 'Access is not fully configured yet.',
    'test_connection' => 'Check sandbox connection',
    'login' => 'Technical username',
    'tax_number' => 'Eight-digit taxpayer number',
    'password' => 'Technical user password',
    'signing_key' => 'XML signing key',
    'exchange_key' => 'XML exchange key (16 characters)',
    'secret_handling' => 'Blank fields keep their saved values. Secrets are never read back into the page.',
    'save' => 'Save encrypted access',
    'saved' => 'NAV access was saved encrypted.',
    'credentials_required' => 'This field is required on the first save.',
    'connection_success' => 'The NAV Online Invoice sandbox authenticated the technical user.',
    'connection_failed' => 'The sandbox connection or authentication failed. Response details are not shown.',
];
