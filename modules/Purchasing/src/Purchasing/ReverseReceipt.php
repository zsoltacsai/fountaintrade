<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Events\PurchaseReceiptReversed;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptReversal;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

final readonly class ReverseReceipt
{
    public const string SOURCE_TYPE = 'purchasing.receipt_reversal';

    public function __construct(
        private StockLedger $ledger,
        private OrderAnnouncer $announcer,
    ) {}

    public function complete(Receipt $receipt, string $reason, ?int $actorId): ReceiptOutcome
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw InvalidPurchase::reversalReasonRequired();
        }

        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $receipt, $reason, $actorId): ReceiptOutcome {
            $order = $receipt->order_id === null
                ? null
                : Order::query()->whereKey($receipt->order_id)->lockForUpdate()->first();
            $locked = Receipt::query()->with('lines')->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if (ReceiptReversal::query()->where('receipt_id', $locked->id)->exists()) {
                return new ReceiptOutcome($this->fresh($locked)->toData(), true, $order?->load('lines'));
            }

            $reversal = ReceiptReversal::query()->create([
                'receipt_id' => $locked->id,
                'reason' => $reason,
                'actor_id' => $actorId,
                'net_total' => $locked->net_total,
                'vat_total' => $locked->vat_total,
                'gross_total' => $locked->gross_total,
                'reversed_at' => now(),
            ]);

            $this->reverseStock($locked, $reversal);

            if ($order !== null) {
                $this->reopenOrder($connection, $order, $locked, $actorId);
            }

            $connection->afterCommit(static fn () => event(new PurchaseReceiptReversed(
                tenantId: $locked->tenant_id,
                receiptId: $locked->id,
                reversalId: $reversal->id,
                supplierId: $locked->supplier_id,
                locationId: $locked->location_id,
                currencyCode: $locked->currency_code,
                netTotal: $locked->net_total,
                vatTotal: $locked->vat_total,
                grossTotal: $locked->gross_total,
                actorId: $actorId,
                occurredAt: $reversal->reversed_at->toImmutable(),
                reason: $reason,
                orderId: $locked->order_id,
            )));

            return new ReceiptOutcome($this->fresh($locked)->toData(), false, $order?->load('lines'));
        }, TransactionAttempts::CONCURRENT_WRITE);
    }

    private function fresh(Receipt $receipt): Receipt
    {
        return Receipt::query()->with(['lines', 'reversal'])->whereKey($receipt->id)->firstOrFail();
    }

    private function reverseStock(Receipt $receipt, ReceiptReversal $reversal): void
    {
        foreach ($receipt->lines as $line) {
            try {
                $this->ledger->record(new StockMovementInput(
                    locationId: $receipt->location_id,
                    productId: $line->product_id,
                    quantity: '-'.$line->quantity,
                    reason: StockMovementReason::Adjustment,
                    note: 'Purchase receipt #'.$receipt->id.' reversal',
                    actorId: $reversal->actor_id,
                    sourceType: self::SOURCE_TYPE,
                    sourceId: $reversal->id,
                ));
            } catch (InsufficientStock|InactiveLocation|InvalidStockMovement) {
                throw InvalidPurchase::reversalStockRejected();
            }
        }
    }

    private function reopenOrder(Connection $connection, Order $order, Receipt $receipt, ?int $actorId): void
    {
        $returned = [];

        foreach ($receipt->lines as $line) {
            if ($line->order_line_id !== null) {
                $returned[$line->order_line_id] = ($returned[$line->order_line_id] ?? 0) + Quantity::thousandths($line->quantity);
            }
        }

        $orderLines = OrderLine::query()->where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
        $complete = true;
        $anyReceived = false;

        foreach ($orderLines as $orderLine) {
            $received = Quantity::thousandths($orderLine->received_quantity);

            if (isset($returned[$orderLine->id])) {
                $received = max(0, $received - $returned[$orderLine->id]);
                $orderLine->update(['received_quantity' => Quantity::format($received)]);
            }

            $complete = $complete && $received >= Quantity::thousandths($orderLine->quantity);
            $anyReceived = $anyReceived || $received > 0;
        }

        $previous = $order->status;

        if ($previous === OrderStatus::ClosedShort) {
            return;
        }

        $next = match (true) {
            $complete => OrderStatus::Received,
            $anyReceived => OrderStatus::PartiallyReceived,
            default => OrderStatus::Ordered,
        };

        if ($next === $previous) {
            return;
        }

        $order->update(['status' => $next]);
        $this->announcer->announce($connection, $order, PurchaseOrderChanged::RECEIPT_REVERSED, $previous, $actorId);
    }
}
