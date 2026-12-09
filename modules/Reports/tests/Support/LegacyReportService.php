<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests\Support;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Reports\Reports\DailySalesRow;
use FountainTrade\Reports\Reports\InvoiceReport;
use FountainTrade\Reports\Reports\ProductSalesRow;
use FountainTrade\Reports\Reports\PurchaseReport;
use FountainTrade\Reports\Reports\PurchaseReportRow;
use FountainTrade\Reports\Reports\ReportPeriod;
use FountainTrade\Reports\Reports\SalesReport;
use FountainTrade\Reports\Reports\StockReportRow;

final readonly class LegacyReportService
{
    public function __construct(
        private SaleDirectory $sales,
        private PurchaseReceiptDirectory $purchases,
        private InvoiceDirectory $invoices,
        private LocationDirectory $locations,
        private StockLedger $stock,
        private ProductCatalog $products,
    ) {}

    public function sales(ReportPeriod $period): SalesReport
    {
        /** @var array<string, array{count: int, net: int, vat: int, gross: int}> $daily */
        $daily = [];

        /** @var array<string, array{quantity: int, net: int, gross: int}> $products */
        $products = [];

        foreach ($this->sales->between($period->from, $period->to) as $sale) {
            $date = $sale->completedAt->toDateString();

            $daily[$date] ??= ['count' => 0, 'net' => 0, 'vat' => 0, 'gross' => 0];
            $daily[$date]['count']++;
            $daily[$date]['net'] += $sale->netTotal;
            $daily[$date]['vat'] += $sale->vatTotal;
            $daily[$date]['gross'] += $sale->grossTotal;

            foreach ($sale->lines as $line) {
                $products[$line->description] ??= ['quantity' => 0, 'net' => 0, 'gross' => 0];
                $products[$line->description]['quantity'] += $this->toMillis($line->quantity);
                $products[$line->description]['net'] += $line->netTotal;
                $products[$line->description]['gross'] += $line->grossTotal;
            }
        }

        ksort($daily);

        $rows = [];

        foreach ($daily as $date => $totals) {
            $rows[] = new DailySalesRow($date, $totals['count'], $totals['net'], $totals['vat'], $totals['gross']);
        }

        $topProducts = [];

        foreach ($products as $description => $totals) {
            $topProducts[] = new ProductSalesRow($description, $this->fromMillis($totals['quantity']), $totals['net'], $totals['gross']);
        }

        usort($topProducts, static fn (ProductSalesRow $left, ProductSalesRow $right): int => [$right->grossTotal, $right->description] <=> [$left->grossTotal, $left->description]);

        $net = 0;
        $vat = 0;
        $gross = 0;
        $count = 0;

        foreach ($daily as $totals) {
            $count += $totals['count'];
            $net += $totals['net'];
            $vat += $totals['vat'];
            $gross += $totals['gross'];
        }

        return new SalesReport($count, $net, $vat, $gross, $rows, array_slice($topProducts, 0, 10));
    }

    public function purchases(ReportPeriod $period): PurchaseReport
    {
        $rows = [];
        $net = 0;
        $vat = 0;
        $gross = 0;

        foreach ($this->purchases->between($period->from, $period->to) as $receipt) {
            $net += $receipt->netTotal;
            $vat += $receipt->vatTotal;
            $gross += $receipt->grossTotal;
            $rows[] = new PurchaseReportRow($receipt->id, $receipt->supplierName, $receipt->receivedAt, $receipt->netTotal, $receipt->vatTotal, $receipt->grossTotal);
        }

        return new PurchaseReport(count($rows), $net, $vat, $gross, $rows);
    }

    public function invoices(ReportPeriod $period): InvoiceReport
    {
        $net = 0;
        $vat = 0;
        $gross = 0;
        $count = 0;

        foreach ($this->invoices->between($period->from, $period->to) as $invoice) {
            $count++;
            $net += $invoice->netTotal;
            $vat += $invoice->vatTotal;
            $gross += $invoice->grossTotal;
        }

        return new InvoiceReport($count, $net, $vat, $gross);
    }

    /**
     * @return list<StockReportRow>
     */
    public function stock(): array
    {
        /** @var array<int, ProductData|null> $cache */
        $cache = [];
        $rows = [];

        foreach ($this->locations->all() as $location) {
            foreach ($this->stock->levelsAt($location->id) as $level) {
                if (! array_key_exists($level->productId, $cache)) {
                    $cache[$level->productId] = $this->products->find($level->productId);
                }

                $product = $cache[$level->productId];

                $rows[] = new StockReportRow($location->id, $location->name, $product?->sku, $product?->name, $level->quantity);
            }
        }

        usort($rows, static fn (StockReportRow $left, StockReportRow $right): int => [$left->locationName, $left->productName] <=> [$right->locationName, $right->productName]);

        return $rows;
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
