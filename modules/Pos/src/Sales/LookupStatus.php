<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

enum LookupStatus: string
{
    case Found = 'found';
    case Unknown = 'unknown';
    case Inactive = 'inactive';
}
