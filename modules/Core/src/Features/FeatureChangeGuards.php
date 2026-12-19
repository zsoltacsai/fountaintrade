<?php

declare(strict_types=1);

namespace FountainTrade\Core\Features;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureChangeRefused;
use FountainTrade\Core\Contracts\Features\FeatureScope;

final readonly class FeatureChangeGuards
{
    /**
     * @param  Closure(): iterable<FeatureChangeGuard>  $guards
     */
    public function __construct(private Closure $guards) {}

    /**
     * @throws FeatureChangeRefused
     */
    public function assertMayDisable(string $flag, FeatureScope $scope): void
    {
        foreach (($this->guards)() as $guard) {
            $guard->assertMayDisable($flag, $scope);
        }
    }
}
