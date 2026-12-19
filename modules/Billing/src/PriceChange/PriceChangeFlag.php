<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;

final readonly class PriceChangeFlag
{
    public const string NAME = 'billing.price-change';

    public function __construct(private FeatureFlags $features) {}

    public function enabled(): bool
    {
        return $this->features->active(self::NAME, FeatureContext::platform());
    }
}
