<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

use RuntimeException;

final class ProposalCannotRun extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?ProposalStatus $closesAs = ProposalStatus::Failed)
    {
        parent::__construct('The proposal cannot run: '.$reason);
    }
}
