<?php

declare(strict_types=1);

namespace App\Storage;

enum MigrationOutcome: string
{
    case Copied = 'copied';
    case WouldCopy = 'would-copy';
    case Identical = 'identical';
    case Conflict = 'conflict';
    case Failed = 'failed';
}
