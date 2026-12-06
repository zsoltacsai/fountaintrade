<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

enum RevertOutcome: string
{
    case Reverted = 'reverted';
    case Skipped = 'skipped';
}
