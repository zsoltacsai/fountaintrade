<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum TenantMembershipStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
