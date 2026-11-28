<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;

final class EnableFeatureFlag extends SwitchFeatureFlag
{
    protected $signature = 'ft:flag:enable {flag : The feature flag name} '.self::SCOPE_OPTIONS.' '.self::ORIGIN_OPTIONS;

    protected $description = 'Turn a feature flag on for the platform, a tenant or a user';

    public function handle(ManagesFeatureFlags $flags): int
    {
        return $this->change($flags, true);
    }
}
