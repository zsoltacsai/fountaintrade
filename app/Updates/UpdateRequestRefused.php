<?php

declare(strict_types=1);

namespace App\Updates;

use RuntimeException;

final class UpdateRequestRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
