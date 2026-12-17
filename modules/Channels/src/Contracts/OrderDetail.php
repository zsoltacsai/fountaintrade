<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OrderDetail
{
    /**
     * @param  list<OrderLineSummary>  $lines
     * @param  array<string, string>  $buyer
     */
    public function __construct(
        public OrderSummary $summary,
        public int $netTotalMinor,
        public int $taxTotalMinor,
        public int $shippingGrossMinor,
        public int $version,
        public array $lines,
        public array $buyer,
        public ?string $buyerNote,
        public ?string $paymentMethodTitle,
        public ?int $customerId = null,
        public ?int $invoiceId = null,
    ) {}
}
