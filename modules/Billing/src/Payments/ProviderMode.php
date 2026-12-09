<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

enum ProviderMode: string
{
    case Test = 'test';
    case Live = 'live';

    public function isLive(): bool
    {
        return $this === self::Live;
    }
}
