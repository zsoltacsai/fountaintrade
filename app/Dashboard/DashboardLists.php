<?php

declare(strict_types=1);

namespace App\Dashboard;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Purchasing\Contracts\OpenPurchaseOrders;

final readonly class DashboardLists
{
    private const int LOW_STOCK_LIMIT = 5;

    private const int RECENT_SALES_LIMIT = 5;

    public function __construct(
        private DashboardWidgets $widgets,
        private LowStockMonitor $lowStock,
        private ProductCatalog $catalog,
        private LocationDirectory $locations,
        private SaleDirectory $sales,
        private OpenPurchaseOrders $purchaseOrders,
        private TenantTimezone $timezones,
    ) {}

    /**
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function lowStock(): array
    {
        $this->widgets->authorize(DashboardWidget::LowStock);

        $summary = $this->lowStock->mostUrgent(self::LOW_STOCK_LIMIT);
        $products = $this->catalog->findMany(array_map(static fn (LowStockItem $item): int => $item->productId, $summary->items));
        $locationNames = [];

        foreach ($this->locations->all() as $location) {
            $locationNames[$location->id] = $location->name;
        }

        return [
            'total' => $summary->total,
            'items' => array_map(static fn (LowStockItem $item): array => [
                'product_id' => $item->productId,
                'name' => ($products[$item->productId] ?? null)?->name,
                'sku' => ($products[$item->productId] ?? null)?->sku,
                'unit' => ($products[$item->productId] ?? null)?->unit,
                'location' => $locationNames[$item->locationId] ?? null,
                'quantity' => $item->quantity,
                'min_quantity' => $item->minQuantity,
                'out_of_stock' => (float) $item->quantity <= 0.0,
            ], $summary->items),
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function recentSales(string $fallbackCurrency): array
    {
        $this->widgets->authorize(DashboardWidget::RecentSales);

        $timezone = $this->timezones->current();

        return [
            'items' => array_map(static fn (SaleData $sale): array => [
                'id' => $sale->id,
                'receipt_number' => $sale->receiptNumber,
                'completed_at' => $sale->completedAt->setTimezone($timezone)->toIso8601String(),
                'payment_method' => $sale->paymentMethod->value,
                'gross' => Money::ofMinor($sale->grossTotal, $sale->currencyCode !== '' ? $sale->currencyCode : $fallbackCurrency),
                'line_count' => count($sale->lines),
                'first_line' => $sale->lines[0]->description ?? null,
                'url' => route('pos.sales.show', ['sale' => $sale->id], absolute: false),
            ], $this->sales->recent(self::RECENT_SALES_LIMIT)),
        ];
    }

    /**
     * @return array{count: int}
     */
    public function openPurchasing(): array
    {
        $this->widgets->authorize(DashboardWidget::OpenPurchasing);

        return ['count' => $this->purchaseOrders->count()];
    }
}
