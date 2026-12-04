<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

use Carbon\CarbonImmutable;

final readonly class ReceiptDataPreview
{
    /**
     * @param  list<array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale_gross_minor: int, modifying_gross_minor: int, total_gross_minor: int}>  $vatCategories
     * @param  list<string>  $blockingRequirements
     */
    public function __construct(
        public CarbonImmutable $applicableDate,
        public string $currencyCode,
        public int $saleDocumentCount,
        public int $modifyingDocumentCount,
        public int $totalGrossMinor,
        public array $vatCategories,
        public array $blockingRequirements,
    ) {}
}
