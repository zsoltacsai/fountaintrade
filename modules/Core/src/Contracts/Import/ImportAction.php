<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

enum ImportAction: string
{
    case Create = 'create';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case Skip = 'skip';
    case Invalid = 'invalid';
}
