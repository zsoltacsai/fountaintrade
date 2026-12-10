<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Models\Order;

final readonly class ReceiptOutcome
{
    public function __construct(
        public PurchaseReceiptData $receipt,
        public bool $replayed,
        public ?Order $order = null,
    ) {}
}
