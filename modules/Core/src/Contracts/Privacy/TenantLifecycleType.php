<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum TenantLifecycleType: string
{
    case Export = 'export';
    case Deletion = 'deletion';
}
