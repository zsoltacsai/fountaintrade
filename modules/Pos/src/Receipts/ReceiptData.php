<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleReturnData;

final readonly class ReceiptData
{
    /**
     * @param  array{name: string, company_name: string|null, tax_number: string|null}  $merchant
     * @param  array{id: int, name: string, code: string, address: string|null}  $location
     * @param  list<array{vat_rate_bp: int, net: int, vat: int, gross: int}>  $vatBreakdown
     * @param  list<SaleReturnData>  $returns
     */
    public function __construct(
        public SaleData $sale,
        public string $receiptToken,
        public string $receiptUrl,
        public string $qrDataUri,
        public array $merchant,
        public array $location,
        public array $vatBreakdown,
        public array $returns,
        public int $returnedNetTotal,
        public int $returnedVatTotal,
        public int $returnedGrossTotal,
        public DocumentKind $documentKind,
    ) {}
}
