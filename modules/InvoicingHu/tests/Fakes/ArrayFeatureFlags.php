<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Fakes;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;

final class ArrayFeatureFlags implements FeatureFlags
{
    /**
     * @param  array<string, list<string>>  $activeForTenants
     */
    public function __construct(private array $activeForTenants = []) {}

    public function active(string $flag, ?FeatureContext $context = null): bool
    {
        return $context?->tenantId !== null && in_array($context->tenantId, $this->activeForTenants[$flag] ?? [], true);
    }

    public function defined(string $flag): bool
    {
        return true;
    }

    public function enabled(?FeatureContext $context = null): array
    {
        return [];
    }
}
