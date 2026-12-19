<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

use RuntimeException;

final class ModelProviderFailed extends RuntimeException
{
    public function __construct(public readonly ModelFailureKind $kind, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct('The model provider failed: '.$kind->value);
    }
}
