<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

enum SyncOutcome: string
{
    case Created = 'created';
    case Replayed = 'replayed';
    case Conflict = 'conflict';
}
