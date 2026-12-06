<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

use RuntimeException;

final class ImportRunException extends RuntimeException
{
    public function __construct(public readonly string $codeName, public readonly int $status = 422)
    {
        parent::__construct($codeName);
    }
}
