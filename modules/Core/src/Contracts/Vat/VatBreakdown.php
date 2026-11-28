<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use FountainTrade\Core\Contracts\Money\Money;

final readonly class VatBreakdown
{
    public function __construct(
        public Money $net,
        public Money $vat,
        public Money $gross,
        public int $rateBasisPoints,
        public ?string $rateCode = null,
    ) {}
}
