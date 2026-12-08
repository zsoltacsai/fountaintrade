<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

enum ConflictKind: string
{
    case Sale = 'sale';
    case Return = 'return';
}
