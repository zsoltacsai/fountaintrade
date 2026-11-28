<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

interface ManagesFeatureFlags
{
    /**
     * @throws UnknownFeatureFlag
     */
    public function set(string $flag, FeatureScope $scope, bool $enabled, FeatureChangeOrigin $origin): bool;

    public function forget(string $flag, FeatureScope $scope, FeatureChangeOrigin $origin): bool;

    /**
     * @param  list<string>  $flags
     */
    public function purge(array $flags, FeatureChangeOrigin $origin): int;
}
