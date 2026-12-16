<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'NAV technical user management',
        'description' => 'The NAV Online Számla technical user credentials are stored encrypted per environment. New credentials replace the old ones only after a successful tokenExchange check; a failed check leaves the previous credentials in place.',
        'environment' => 'Environment',
        'environment_test' => 'Test (api-test.onlineszamla.nav.gov.hu)',
        'environment_production' => 'Production (api.onlineszamla.nav.gov.hu)',
        'environment_unavailable' => 'The production environment is not yet enabled on the platform.',
        'configured' => 'Active credentials: configured.',
        'not_configured' => 'Active credentials: none.',
        'verified_at' => 'Last successful check: :time',
        'never_verified' => 'The active credentials have not been verified yet.',
        'pending' => 'Credentials awaiting verification are saved (they are deleted within 24 hours).',
        'last_attempt' => 'Error code of the last check: :code',
        'login' => 'Technical user name',
        'password' => 'Technical user password',
        'tax_number' => '8-digit base of the taxpayer tax number',
        'signing_key' => 'XML signing key',
        'exchange_key' => 'XML exchange key (16 characters)',
        'current_password' => 'Your account password to confirm',
        'secret_handling' => 'All five values are required. The interface never reads secrets back and they are never logged.',
        'submit' => 'Save and verify',
        'verify_pending' => 'Verify again',
        'discard_pending' => 'Delete pending credentials',
        'revoke' => 'Revoke the active credentials',
        'revoke_description' => 'After revocation no NAV call is made with this environment until you verify new credentials.',
    ],
    'activated' => 'The NAV technical user was verified and the new credentials are active.',
    'verification_failed' => 'The NAV technical user could not be verified; the previous credentials are unchanged.',
    'revoked' => 'The active NAV credentials were revoked; no NAV call is made with them any more.',
    'discarded' => 'The pending NAV credentials were deleted.',
    'errors' => [
        'password_invalid' => 'The password is incorrect.',
        'two_factor_required' => 'Managing NAV keys requires two-factor authentication. Turn it on in your account security page.',
        'tax_number_mismatch' => 'The tax number does not match the first 8 digits of the tax number in the tenant\'s invoicing details.',
        'nothing_pending' => 'There are no pending NAV credentials.',
        'software_not_ready' => 'The platform\'s NAV software identifier or software data is not set up correctly, so credentials cannot be verified now. Contact the platform operator.',
        'credentials_incomplete' => 'Provide all five NAV values in the expected format.',
    ],
];
