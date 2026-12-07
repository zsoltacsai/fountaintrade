<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class PaymentBreakdownRow
{
    public function __construct(
        public PaymentMethod $paymentMethod,
        public int $salesCount,
        public int $salesGross,
        public int $returnsCount,
        public int $returnsGross,
        public int $netGross,
        public int $salesRounding = 0,
        public int $returnsRounding = 0,
    ) {}
}
