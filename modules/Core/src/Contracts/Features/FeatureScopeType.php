<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

enum FeatureScopeType: string
{
    case Platform = 'platform';
    case Tenant = 'tenant';
    case User = 'user';
}
