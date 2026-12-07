<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

use Carbon\CarbonImmutable;

/**
 * @phpstan-type VatCategoryRow array{
 *     vat_rate_basis_points: int,
 *     vat_rate_code: ?string,
 *     vat_treatment: ?string,
 *     nav_category_name: ?string,
 *     sale_net_minor: int,
 *     sale_vat_minor: int,
 *     sale_gross_minor: int,
 *     modifying_net_minor: int,
 *     modifying_vat_minor: int,
 *     modifying_gross_minor: int,
 *     total_net_minor: int,
 *     total_vat_minor: int,
 *     total_gross_minor: int,
 *     sale_rounding_minor: int,
 *     modifying_rounding_minor: int,
 *     total_rounding_minor: int,
 *     sale_settled_minor: int,
 *     modifying_settled_minor: int,
 *     total_settled_minor: int,
 * }
 */
final readonly class ReceiptDataPreview
{
    /**
     * @param  list<VatCategoryRow>  $vatCategories
     * @param  list<string>  $blockingRequirements
     */
    public function __construct(
        public CarbonImmutable $applicableDate,
        public string $currencyCode,
        public int $saleDocumentCount,
        public int $modifyingDocumentCount,
        public int $totalNetMinor,
        public int $totalVatMinor,
        public int $totalGrossMinor,
        public array $vatCategories,
        public array $blockingRequirements,
        public ?string $startSerialNumber = null,
        public int $totalRoundingMinor = 0,
        public int $totalSettledMinor = 0,
    ) {}
}
