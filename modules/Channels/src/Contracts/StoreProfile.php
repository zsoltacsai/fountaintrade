<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class StoreProfile
{
    public function __construct(
        public string $name,
        public string $url,
        public string $currencyCode,
        public ?bool $pricesIncludeTax,
        public ?string $platformVersion,
    ) {}
}
