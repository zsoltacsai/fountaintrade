<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

final readonly class CompletionInput
{
    public function __construct(
        public string $operationKey,
        public string $goodQuantity,
        public string $scrapQuantity = '0',
        public ?string $lotNumber = null,
        public ?string $expiresOn = null,
    ) {}
}
