<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

interface FeatureChangeGuard
{
    public const string TAG = 'core.feature-change-guards';

    /**
     * @throws FeatureChangeRefused
     */
    public function assertMayDisable(string $flag, FeatureScope $scope): void;
}
