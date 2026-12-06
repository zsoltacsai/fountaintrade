<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

enum ImportOutcome: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    case Skipped = 'skipped';
    case Failed = 'failed';
}
