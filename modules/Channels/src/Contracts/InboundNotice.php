<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class InboundNotice
{
    public function __construct(
        public string $deliveryId,
        public string $topic,
        public string $resourceType,
        public string $externalId,
        public string $payloadHash,
        public ?int $signedAt = null,
        public ?string $nonce = null,
    ) {}
}
