<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final readonly class LastPurchasePrices
{
    public const int MAX_PRODUCTS = 100;

    public function __construct(
        private TenantContext $tenantContext,
        private PurchaseLinePreparer $preparer,
    ) {}

    /**
     * @param  list<int>  $productIds
     * @return array<int, LastPurchasePrice>
     */
    public function forProducts(array $productIds, ?int $supplierId = null): array
    {
        $productIds = array_slice(array_values(array_unique($productIds)), 0, self::MAX_PRODUCTS);

        if ($productIds === []) {
            return [];
        }

        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($tenantId < 1) {
            throw InvalidPurchase::unknownTenant();
        }

        $currency = $this->preparer->currencyCode();
        $prices = [];

        if ($supplierId !== null) {
            foreach ($this->latest($tenantId, $currency, $productIds, $supplierId) as $row) {
                $prices[(int) $row->product_id] = $this->price($row, true);
            }
        }

        $missing = array_values(array_diff($productIds, array_keys($prices)));

        if ($missing !== []) {
            foreach ($this->latest($tenantId, $currency, $missing, null) as $row) {
                $prices[(int) $row->product_id] = $this->price($row, false);
            }
        }

        return $prices;
    }

    /**
     * @param  list<int>  $productIds
     * @return list<object{product_id: int|string, unit_cost_net: int|string, vat_rate_basis_points: int|string, currency_code: string, receipt_id: int|string, supplier_id: int|string|null, supplier_name: string|null, received_at: string}>
     */
    private function latest(int $tenantId, string $currency, array $productIds, ?int $supplierId): array
    {
        $ranked = DB::table('purchasing_receipt_lines as lines')
            ->join('purchasing_receipts as receipts', static function (JoinClause $join): void {
                $join->on('receipts.tenant_id', '=', 'lines.tenant_id')
                    ->on('receipts.id', '=', 'lines.receipt_id');
            })
            ->where('lines.tenant_id', $tenantId)
            ->where('receipts.currency_code', $currency)
            ->where('lines.unit_cost_net', '>', 0)
            ->whereNotExists(static function ($reversal): void {
                $reversal->selectRaw('1')
                    ->from('purchasing_receipt_reversals as reversals')
                    ->whereColumn('reversals.tenant_id', 'receipts.tenant_id')
                    ->whereColumn('reversals.receipt_id', 'receipts.id');
            })
            ->whereIn('lines.product_id', $productIds)
            ->when($supplierId !== null, static fn ($query) => $query->where('receipts.supplier_id', $supplierId))
            ->selectRaw(
                'lines.product_id, lines.unit_cost_net, lines.vat_rate_basis_points, receipts.id as receipt_id, '
                .'receipts.supplier_id, receipts.supplier_name, receipts.currency_code, receipts.received_at, '
                .'ROW_NUMBER() OVER (PARTITION BY lines.product_id ORDER BY receipts.received_at DESC, receipts.id DESC, lines.id DESC) as price_rank',
            );

        /** @var list<object{product_id: int|string, unit_cost_net: int|string, vat_rate_basis_points: int|string, currency_code: string, receipt_id: int|string, supplier_id: int|string|null, supplier_name: string|null, received_at: string}> $rows */
        $rows = array_values(DB::query()
            ->fromSub($ranked, 'ranked')
            ->where('price_rank', 1)
            ->get()
            ->all());

        return $rows;
    }

    /**
     * @param  object{product_id: int|string, unit_cost_net: int|string, vat_rate_basis_points: int|string, currency_code: string, receipt_id: int|string, supplier_id: int|string|null, supplier_name: string|null, received_at: string}  $row
     */
    private function price(object $row, bool $fromRequestedSupplier): LastPurchasePrice
    {
        return new LastPurchasePrice(
            productId: (int) $row->product_id,
            unitCostNet: (int) $row->unit_cost_net,
            vatRateBasisPoints: (int) $row->vat_rate_basis_points,
            currencyCode: (string) $row->currency_code,
            receiptId: (int) $row->receipt_id,
            supplierId: $row->supplier_id === null ? null : (int) $row->supplier_id,
            supplierName: $row->supplier_name === null ? null : (string) $row->supplier_name,
            receivedAt: CarbonImmutable::parse((string) $row->received_at),
            fromRequestedSupplier: $fromRequestedSupplier,
        );
    }
}
