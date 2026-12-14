<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum LinkStatus: string
{
    case Publishing = 'publishing';
    case Linked = 'linked';
    case Broken = 'broken';
    case Excluded = 'excluded';
    case Conflict = 'conflict';
}
