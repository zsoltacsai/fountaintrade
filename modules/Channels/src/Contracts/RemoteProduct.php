<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class RemoteProduct
{
    public function __construct(
        public string $externalId,
        public ?string $externalParentId,
        public ?string $sku,
        public string $name,
        public bool $stockManaged,
        public ?string $stockQuantity,
        public ?int $priceMinor = null,
        public ?string $barcode = null,
        public ?string $publishKey = null,
    ) {}
}
