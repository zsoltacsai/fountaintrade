<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

interface FeatureFlags
{
    public function active(string $flag, ?FeatureContext $context = null): bool;

    public function defined(string $flag): bool;

    /**
     * @return list<string>
     */
    public function enabled(?FeatureContext $context = null): array;
}
