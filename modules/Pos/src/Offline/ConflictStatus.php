<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

enum ConflictStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
