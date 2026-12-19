<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

use RuntimeException;

final class AdviceRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('The stock advice was refused: '.$reason);
    }
}
