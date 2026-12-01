<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class VatBreakdownRow
{
    public function __construct(
        public int $vatRateBasisPoints,
        public int $salesNet,
        public int $salesVat,
        public int $salesGross,
        public int $returnsNet,
        public int $returnsVat,
        public int $returnsGross,
        public int $net,
        public int $vat,
        public int $gross,
    ) {}
}
