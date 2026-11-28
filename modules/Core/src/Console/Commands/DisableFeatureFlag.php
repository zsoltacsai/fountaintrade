<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;

final class DisableFeatureFlag extends SwitchFeatureFlag
{
    protected $signature = 'ft:flag:disable {flag : The feature flag name} '.self::SCOPE_OPTIONS.' '.self::ORIGIN_OPTIONS;

    protected $description = 'Turn a feature flag off for the platform, a tenant or a user';

    public function handle(ManagesFeatureFlags $flags): int
    {
        return $this->change($flags, false);
    }
}
