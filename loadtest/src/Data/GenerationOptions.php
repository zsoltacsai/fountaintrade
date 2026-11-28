<?php

declare(strict_types=1);

namespace LoadTest\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class GenerationOptions
{
    public function __construct(
        public int $tenants,
        public int $days,
        public CarbonImmutable $lastDay,
        public float $salesFactor = 1.0,
        public float $productsFactor = 1.0,
    ) {
        if ($tenants < 1 || $days < 1 || $salesFactor <= 0 || $productsFactor <= 0) {
            throw new InvalidArgumentException('Tenants and days must be positive, factors greater than zero.');
        }
    }

    public function firstDay(): CarbonImmutable
    {
        return $this->lastDay->subDays($this->days - 1)->startOfDay();
    }

    public function productCount(TenantSize $size): int
    {
        return max(1, (int) round($size->productCount() * $this->productsFactor));
    }

    public function salesPerDay(TenantSize $size): int
    {
        return max(1, (int) round($size->salesPerDay() * $this->salesFactor));
    }
}
