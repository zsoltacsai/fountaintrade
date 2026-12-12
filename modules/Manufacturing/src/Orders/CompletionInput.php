<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

final readonly class CompletionInput
{
    /**
     * @param  array<int, int>  $substitutions  component product id => substitute product id
     * @param  array<int, string>  $byProducts  by-product id => quantity override
     */
    public function __construct(
        public string $operationKey,
        public string $goodQuantity,
        public string $scrapQuantity = '0',
        public ?string $lotNumber = null,
        public ?string $expiresOn = null,
        public array $substitutions = [],
        public array $byProducts = [],
    ) {}
}
