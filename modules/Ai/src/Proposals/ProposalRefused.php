<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

use RuntimeException;

final class ProposalRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('The proposal was refused: '.$reason);
    }
}
