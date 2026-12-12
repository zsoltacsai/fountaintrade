<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

final readonly class RemoteOrder
{
    /**
     * @param  list<RemoteOrderLine>  $lines
     * @param  array<string, string>  $buyer
     */
    public function __construct(
        public string $externalId,
        public string $number,
        public string $externalStatus,
        public string $currencyCode,
        public int $netTotalMinor,
        public int $taxTotalMinor,
        public int $grossTotalMinor,
        public int $shippingGrossMinor,
        public int $discountGrossMinor,
        public bool $pricesIncludeTax,
        public CarbonImmutable $placedAt,
        public CarbonImmutable $modifiedAt,
        public array $lines,
        public array $buyer,
        public ?string $buyerNote = null,
        public ?string $paymentMethodTitle = null,
        public ?CarbonImmutable $paidAt = null,
        public ?string $revision = null,
    ) {}
}
