<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Vat\VatTreatment;

final readonly class ProductData
{
    /**
     * @param  list<string>  $secondaryBarcodes
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public string $sku,
        public string $name,
        public ProductType $type,
        public ?string $description,
        public bool $active,
        public ?int $categoryId = null,
        public ?string $unit = null,
        public ?string $primaryBarcode = null,
        public array $secondaryBarcodes = [],
        public ?Money $salePriceNet = null,
        public ?Money $salePriceGross = null,
        public ?Money $purchasePriceNet = null,
        public ?string $vatRateCode = null,
        public ?int $vatRateBasisPoints = null,
        public ?VatTreatment $vatTreatment = null,
        public ?int $brandId = null,
        public bool $archived = false,
        public ?CarbonImmutable $updatedAt = null,
        public bool $hasImage = false,
    ) {}

    /**
     * @return list<string>
     */
    public function barcodes(): array
    {
        return $this->primaryBarcode === null ? $this->secondaryBarcodes : [$this->primaryBarcode, ...$this->secondaryBarcodes];
    }
}
