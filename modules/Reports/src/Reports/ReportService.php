<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Reports;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Pos\Contracts\SaleReportSource;
use FountainTrade\Purchasing\Contracts\PurchaseReportSource;

final readonly class ReportService
{
    private const int TOP_PRODUCTS = 10;

    private const int CANDIDATE_BUFFER = 500;

    public function __construct(
        private SaleReportSource $saleReports,
        private PurchaseReportSource $purchaseReports,
        private InvoiceReportSource $invoiceReports,
        private LocationDirectory $locations,
        private StockLedger $stock,
        private ProductCatalog $products,
    ) {}

    public function sales(ReportPeriod $period): SalesReport
    {
        $rows = [];
        $net = 0;
        $vat = 0;
        $gross = 0;
        $count = 0;

        foreach ($this->saleReports->dailyTotals($period->from, $period->to) as $day) {
            $rows[] = new DailySalesRow($day->date, $day->count, $day->netTotal, $day->vatTotal, $day->grossTotal);
            $count += $day->count;
            $net += $day->netTotal;
            $vat += $day->vatTotal;
            $gross += $day->grossTotal;
        }

        return new SalesReport($count, $net, $vat, $gross, $rows, $this->topProducts($period));
    }

    public function purchases(ReportPeriod $period): PurchaseReport
    {
        $rows = [];
        $net = 0;
        $vat = 0;
        $gross = 0;

        foreach ($this->purchaseReports->receiptsBetween($period->from, $period->to) as $receipt) {
            $net += $receipt->netTotal;
            $vat += $receipt->vatTotal;
            $gross += $receipt->grossTotal;
            $rows[] = new PurchaseReportRow($receipt->id, $receipt->supplierName, $receipt->receivedAt, $receipt->netTotal, $receipt->vatTotal, $receipt->grossTotal);
        }

        return new PurchaseReport(count($rows), $net, $vat, $gross, $rows);
    }

    public function invoices(ReportPeriod $period): InvoiceReport
    {
        $totals = $this->invoiceReports->totalsBetween($period->from, $period->to);

        return new InvoiceReport($totals->count, $totals->netTotal, $totals->vatTotal, $totals->grossTotal);
    }

    /**
     * @return list<StockReportRow>
     */
    public function stock(): array
    {
        $levels = [];

        foreach ($this->locations->all() as $location) {
            foreach ($this->stock->levelsAt($location->id) as $level) {
                $levels[] = [$location, $level];
            }
        }

        $products = $this->products->findMany(array_map(static fn (array $pair): int => $pair[1]->productId, $levels));
        $rows = [];

        foreach ($levels as [$location, $level]) {
            $product = $products[$level->productId] ?? null;

            $rows[] = new StockReportRow($location->id, $location->name, $product?->sku, $product?->name, $level->quantity);
        }

        usort($rows, static fn (StockReportRow $left, StockReportRow $right): int => [$left->locationName, $left->productName] <=> [$right->locationName, $right->productName]);

        return $rows;
    }

    /**
     * @return list<ProductSalesRow>
     */
    private function topProducts(ReportPeriod $period): array
    {
        $candidates = [];

        foreach ($this->saleReports->productTotals($period->from, $period->to) as $product) {
            $candidates[] = new ProductSalesRow($product->description, $this->fromMillis($this->toMillis($product->quantity)), $product->netTotal, $product->grossTotal);

            if (count($candidates) >= self::CANDIDATE_BUFFER) {
                $candidates = $this->rankedTop($candidates);
            }
        }

        return $this->rankedTop($candidates);
    }

    /**
     * @param  list<ProductSalesRow>  $rows
     * @return list<ProductSalesRow>
     */
    private function rankedTop(array $rows): array
    {
        usort($rows, static fn (ProductSalesRow $left, ProductSalesRow $right): int => [$right->grossTotal, $right->description] <=> [$left->grossTotal, $left->description]);

        return array_slice($rows, 0, self::TOP_PRODUCTS);
    }

    private function toMillis(string $quantity): int
    {
        $parts = explode('.', $quantity, 2);
        $fraction = substr(str_pad($parts[1] ?? '', 3, '0'), 0, 3);

        return ((int) $parts[0]) * 1000 + (int) $fraction;
    }

    private function fromMillis(int $millis): string
    {
        return sprintf('%d.%03d', intdiv($millis, 1000), $millis % 1000);
    }
}
