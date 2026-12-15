<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Dashboard\DashboardWidgets;
use App\Dashboard\Granularity;
use App\Dashboard\SalesDashboard;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Purchasing\Contracts\OpenPurchaseOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class DashboardDataController
{
    private const int LOW_STOCK_LIMIT = 5;

    private const int RECENT_SALES_LIMIT = 5;

    public function __construct(
        private DashboardWidgets $widgets,
        private SalesDashboard $sales,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private TenantTimezone $timezones,
    ) {}

    public function summary(): JsonResponse
    {
        abort_unless($this->widgets->revenue(), 403);

        return $this->respond($this->sales->summary($this->currencyCode()));
    }

    public function series(Request $request): JsonResponse
    {
        abort_unless($this->widgets->revenue(), 403);

        $granularity = Granularity::tryFrom((string) $request->query('granularity', Granularity::Day->value));

        abort_if($granularity === null, 422);

        return $this->respond($this->sales->series($granularity, $this->currencyCode()));
    }

    public function lowStock(LowStockMonitor $monitor, ProductCatalog $catalog, LocationDirectory $locations): JsonResponse
    {
        abort_unless($this->widgets->lowStock(), 403);

        $items = $monitor->lowStock();
        usort($items, static fn (LowStockItem $left, LowStockItem $right): int => self::urgency($left) <=> self::urgency($right));
        $top = array_slice($items, 0, self::LOW_STOCK_LIMIT);
        $products = $catalog->findMany(array_map(static fn (LowStockItem $item): int => $item->productId, $top));
        $locationNames = [];

        foreach ($locations->all() as $location) {
            $locationNames[$location->id] = $location->name;
        }

        return $this->respond([
            'total' => count($items),
            'items' => array_map(static fn (LowStockItem $item): array => [
                'product_id' => $item->productId,
                'name' => ($products[$item->productId] ?? null)?->name,
                'sku' => ($products[$item->productId] ?? null)?->sku,
                'unit' => ($products[$item->productId] ?? null)?->unit,
                'location' => $locationNames[$item->locationId] ?? null,
                'quantity' => $item->quantity,
                'min_quantity' => $item->minQuantity,
                'out_of_stock' => (float) $item->quantity <= 0.0,
            ], $top),
        ]);
    }

    public function recentSales(SaleDirectory $sales): JsonResponse
    {
        abort_unless($this->widgets->recentSales(), 403);

        $timezone = $this->timezones->current();
        $currency = $this->currencyCode();

        return $this->respond([
            'items' => array_map(static fn (SaleData $sale): array => [
                'id' => $sale->id,
                'receipt_number' => $sale->receiptNumber,
                'completed_at' => $sale->completedAt->setTimezone($timezone)->toIso8601String(),
                'payment_method' => $sale->paymentMethod->value,
                'gross' => Money::ofMinor($sale->grossTotal, $sale->currencyCode !== '' ? $sale->currencyCode : $currency),
                'line_count' => count($sale->lines),
                'first_line' => $sale->lines[0]->description ?? null,
                'url' => route('pos.sales.show', ['sale' => $sale->id], absolute: false),
            ], $sales->recent(self::RECENT_SALES_LIMIT)),
        ]);
    }

    public function openPurchasing(OpenPurchaseOrders $orders): JsonResponse
    {
        abort_unless($this->widgets->openPurchasing(), 403);

        return $this->respond(['count' => $orders->count()]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    private static function urgency(LowStockItem $item): float
    {
        $minimum = (float) $item->minQuantity;

        return $minimum > 0.0 ? (float) $item->quantity / $minimum : (float) $item->quantity;
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }
}
