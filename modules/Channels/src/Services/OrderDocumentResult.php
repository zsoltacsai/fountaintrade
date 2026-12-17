<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class OrderDocumentResult
{
    public function __construct(
        public int $orderId,
        public ?int $customerId,
        public ?int $invoiceId,
        public bool $created,
    ) {}
}
