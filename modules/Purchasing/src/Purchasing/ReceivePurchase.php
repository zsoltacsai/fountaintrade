<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptLine;
use Illuminate\Support\Facades\DB;

final readonly class ReceivePurchase
{
    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private SupplierDirectory $suppliers,
        private ProductCatalog $products,
        private LocationDirectory $locations,
        private StockLedger $ledger,
        private VatCalculator $vat,
    ) {}

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     */
    public function complete(
        int $locationId,
        ?int $supplierId,
        ?string $note,
        ?int $actorId,
        array $lines,
    ): PurchaseReceiptData {
        $currency = $this->currencyCode();
        $supplier = $supplierId === null ? null : $this->suppliers->find($supplierId);

        if ($supplierId !== null && $supplier === null) {
            throw InvalidPurchase::unknownSupplier();
        }

        $location = $this->locations->find($locationId);

        if ($location === null) {
            throw InvalidPurchase::unknownLocation();
        }

        if (! $location->active) {
            throw InvalidPurchase::inactiveLocation();
        }

        $prepared = $this->prepareLines($lines, $currency);
        $totals = $this->totals($prepared, $currency);
        $connection = DB::connection();

        $receipt = $connection->transaction(function () use (
            $connection,
            $locationId,
            $supplier,
            $prepared,
            $totals,
            $currency,
            $note,
            $actorId,
        ): Receipt {
            $receipt = Receipt::query()->create([
                'supplier_id' => $supplier?->id,
                'supplier_name' => $supplier?->name,
                'location_id' => $locationId,
                'currency_code' => $currency,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'note' => $note,
                'actor_id' => $actorId,
                'received_at' => now(),
            ]);

            foreach ($prepared as $line) {
                ReceiptLine::query()->create([
                    'receipt_id' => $receipt->id,
                    'product_id' => $line['product_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_cost_net' => $line['unit_cost_net']->minorAmount(),
                    'vat_rate_basis_points' => $line['vat_rate_bp'],
                    'net_total' => $line['net']->minorAmount(),
                    'vat_total' => $line['vat']->minorAmount(),
                    'gross_total' => $line['gross']->minorAmount(),
                ]);
            }

            foreach ($prepared as $line) {
                $this->ledger->record(new StockMovementInput(
                    locationId: $locationId,
                    productId: $line['product_id'],
                    quantity: $line['quantity'],
                    reason: StockMovementReason::Receipt,
                    note: 'Purchase receipt #'.$receipt->id,
                    actorId: $actorId,
                ));
            }

            $connection->afterCommit(static fn () => event(new PurchaseReceived(
                tenantId: $receipt->tenant_id,
                receiptId: $receipt->id,
                supplierId: $receipt->supplier_id,
                locationId: $receipt->location_id,
                currencyCode: $receipt->currency_code,
                netTotal: $receipt->net_total,
                vatTotal: $receipt->vat_total,
                grossTotal: $receipt->gross_total,
                actorId: $receipt->actor_id,
                occurredAt: $receipt->received_at->toImmutable(),
            )));

            return $receipt;
        });

        return $receipt->load('lines')->toData();
    }

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     * @return list<array{product_id: int, description: string, quantity: string, unit_cost_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>
     */
    private function prepareLines(array $lines, string $currency): array
    {
        if ($lines === []) {
            throw InvalidPurchase::emptyLines();
        }

        $prepared = [];

        foreach ($lines as $line) {
            $sku = trim($line['product_sku']);
            $quantity = str_replace(',', '.', trim($line['quantity']));

            if ($sku === '' || preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                throw InvalidPurchase::invalidLine();
            }

            $product = $this->products->findBySku($sku);

            if ($product === null) {
                throw InvalidPurchase::unknownProduct($sku);
            }

            if (! $product->active) {
                throw InvalidPurchase::inactiveProduct($sku);
            }

            $unitNet = Money::ofMajor($line['unit_cost'], $currency, RoundingRule::HalfUp);
            $net = $unitNet->multipliedBy($quantity, RoundingRule::HalfUp);
            $breakdown = $this->vat->fromNet($net, $line['vat_rate_bp']);

            $prepared[] = [
                'product_id' => $product->id,
                'description' => mb_substr($product->name, 0, 255),
                'quantity' => $quantity,
                'unit_cost_net' => $unitNet,
                'vat_rate_bp' => $line['vat_rate_bp'],
                'net' => $breakdown->net,
                'vat' => $breakdown->vat,
                'gross' => $breakdown->gross,
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<array{net: Money, vat: Money, gross: Money}>  $prepared
     * @return array{net: Money, vat: Money, gross: Money}
     */
    private function totals(array $prepared, string $currency): array
    {
        $net = Money::zero($currency);
        $vat = Money::zero($currency);
        $gross = Money::zero($currency);

        foreach ($prepared as $line) {
            $net = $net->plus($line['net']);
            $vat = $vat->plus($line['vat']);
            $gross = $gross->plus($line['gross']);
        }

        return ['net' => $net, 'vat' => $vat, 'gross' => $gross];
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            throw InvalidPurchase::unknownTenant();
        }

        return $tenant->summary->currencyCode;
    }
}
