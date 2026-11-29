<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use Illuminate\Contracts\Auth\Authenticatable;

final readonly class NoPlatformAdministration implements PlatformAdministration
{
    public function isAdministrator(Authenticatable $administrator): bool
    {
        return false;
    }
}
