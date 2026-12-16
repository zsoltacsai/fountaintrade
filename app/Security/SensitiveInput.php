<?php

declare(strict_types=1);

namespace App\Security;

final class SensitiveInput
{
    /** @var list<string> */
    public const array DONT_FLASH = [
        'current_password',
        'password',
        'password_confirmation',
        'pin',
        'code',
        'recovery_code',
        'token',
        'secret',
        'api_key',
        'signing_key',
        'exchange_key',
    ];
}
