<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

final readonly class CashRegisterData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $locationId,
        public string $name,
        public string $currencyCode,
        public bool $active,
    ) {}
}
