<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

final readonly class CheckoutRedirect
{
    public function __construct(
        public string $providerSessionRef,
        public string $url,
    ) {}
}
