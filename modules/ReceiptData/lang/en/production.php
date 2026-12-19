<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Production NAV eNyugta connection',
        'description' => 'Only the tenant Owner can approve production use and store the production technical user. Nothing is sent to the NAV production host until the platform switch, the production feature flag and your approval are all in place.',
        'platform_disabled' => 'The production NAV eNyugta connection is not enabled on the platform yet, so it cannot be approved or verified.',
        'secret_handling' => 'The five values are checked with NAV before they are saved. The interface never reads secrets back and they are never logged.',
    ],
    'approval' => [
        'title' => 'Approve production use',
        'not_approved' => 'Production use is not approved.',
        'approved_at' => 'Production use approved on :time.',
        'open_work' => ':count production submission(s) are still open, so the approval cannot be withdrawn now.',
        'confirmation' => 'Type the company\'s tax number or exact legal name to confirm',
        'confirmation_hint' => 'Company: :name, tax number: :tax',
        'submit' => 'Approve production use',
        'revoke' => 'Withdraw the approval',
        'revoke_description' => 'After withdrawal the production host cannot be used or verified for this tenant. It is refused while a production submission is still open.',
        'approved' => 'Production use was approved.',
        'revoked' => 'The approval of production use was withdrawn.',
    ],
    'credentials' => [
        'title' => 'Production technical user',
        'configured' => 'Production credentials: stored.',
        'not_configured' => 'Production credentials: none.',
        'verified_at' => 'Verified with NAV on :time.',
        'needs_approval' => 'Approve production use first.',
        'login' => 'Technical user name',
        'password' => 'Technical user password',
        'tax_number' => 'Tax number (first 8 digits are checked against the company)',
        'signing_key' => 'XML signing key',
        'exchange_key' => 'XML exchange key',
        'current_password' => 'Your account password to confirm',
        'submit' => 'Verify with NAV and save',
        'revoke' => 'Delete the production credentials',
        'saved' => 'The production credentials were verified with NAV and saved.',
        'revoked' => 'The production credentials were deleted.',
    ],
    'errors' => [
        'two_factor_required' => 'This needs two-factor authentication. Turn it on in your account security page.',
        'password_invalid' => 'The password is incorrect.',
        'confirmation_mismatch' => 'The typed text does not match the company\'s tax number or legal name.',
        'not_approved' => 'Approve production use first.',
        'credentials_incomplete' => 'Provide all five NAV values.',
        'tax_number_mismatch' => 'The tax number does not match the first 8 digits of the tax number in the tenant\'s invoicing details.',
        'verification_failed' => 'NAV did not accept the credentials, so nothing was saved. Check the five values and try again.',
        'production_work_open' => 'The approval cannot be withdrawn while a production submission is still open.',
    ],
    'guard' => [
        'open_work' => ':count open production eNyugta submission(s) exist. Turning the production flag off would stop them from being delivered. Wait until they are finished.',
        'user_scope' => 'The production eNyugta flag only applies at platform or tenant level; a per-user override is not allowed.',
    ],
];
