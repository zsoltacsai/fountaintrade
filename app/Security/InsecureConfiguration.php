<?php

declare(strict_types=1);

namespace App\Security;

use RuntimeException;

final class InsecureConfiguration extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self('Refusing to boot in production: '.$reason);
    }
}
