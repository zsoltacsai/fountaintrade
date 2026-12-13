<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class RemoteOrderLine
{
    public function __construct(
        public string $externalLineId,
        public string $kind,
        public string $externalProductId,
        public ?string $sku,
        public string $name,
        public string $quantity,
        public int $unitPriceNetMinor,
        public int $unitPriceGrossMinor,
        public ?int $vatRateBasisPoints,
        public int $lineNetMinor,
        public int $lineTaxMinor,
        public int $lineGrossMinor,
    ) {}
}
