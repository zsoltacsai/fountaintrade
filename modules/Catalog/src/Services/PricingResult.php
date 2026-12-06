<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

final readonly class PricingResult
{
    /**
     * @param  list<ProductIssue>  $issues
     */
    public function __construct(
        public bool $touched,
        public ?int $saleNet,
        public ?int $saleGross,
        public ?int $purchaseNet,
        public ?string $vatRateCode,
        public ?string $currencyCode,
        public array $issues = [],
    ) {}

    public function hasPrices(): bool
    {
        return $this->saleNet !== null || $this->saleGross !== null || $this->purchaseNet !== null;
    }

    public static function untouched(): self
    {
        return new self(false, null, null, null, null, null);
    }
}
