<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum TenantAccessMode: string
{
    case Full = 'full';
    case ReadOnly = 'read_only';
}
