<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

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
        private PurchaseLinePreparer $preparer,
        private SupplierDirectory $suppliers,
        private LocationDirectory $locations,
        private StockLedger $ledger,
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
        $currency = $this->preparer->currencyCode();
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

        $prepared = $this->preparer->prepare($lines, $currency);
        $totals = $this->preparer->totals($prepared, $currency);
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
}
