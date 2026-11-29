<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;

interface PlatformAdministration
{
    public const string GUARD = 'platform';

    public function isAdministrator(Authenticatable $administrator): bool;
}
