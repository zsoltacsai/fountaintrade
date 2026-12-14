<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class CandidateRow
{
    public function __construct(
        public int $id,
        public string $externalId,
        public ?string $externalParentId,
        public ?string $externalSku,
        public string $name,
        public string $bucket,
        public string $decision,
        public ?int $matchedProductId,
        public ?string $matchedProductSku,
        public ?string $matchedProductName,
        public ?string $matchedBy,
        public ?string $reason = null,
    ) {}
}
