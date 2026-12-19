<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

enum ProposalStatus: string
{
    case Pending = 'pending';
    case Executed = 'executed';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Failed = 'failed';
}
