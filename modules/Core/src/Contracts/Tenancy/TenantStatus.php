<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum TenantStatus: string
{
    case Active = 'active';
    case Trial = 'trial';
    case Suspended = 'suspended';
}
