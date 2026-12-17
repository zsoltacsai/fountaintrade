<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use Illuminate\Support\Facades\RateLimiter;

final readonly class NavThrottle
{
    public function attempt(NavEnvironment $environment, string $operation): bool
    {
        $limit = config('invoicing-hu.nav.requests_per_second', 10);

        if (! is_int($limit) || $limit < 1) {
            return true;
        }

        return RateLimiter::attempt(
            'invoicing-hu:nav:'.$environment->value.':'.$operation,
            $limit,
            static fn (): bool => true,
            1,
        ) === true;
    }
}
