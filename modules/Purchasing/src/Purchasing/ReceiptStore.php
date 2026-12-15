<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptLine;
use Illuminate\Database\Connection;

final readonly class ReceiptStore
{
    public const string SOURCE_TYPE = 'purchasing.receipt';

    public function __construct(private StockLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function replay(?string $idempotencyKey, string $fingerprint): ?ReceiptOutcome
    {
        if ($idempotencyKey === null) {
            return null;
        }

        $receipt = Receipt::query()->with(['lines', 'reversal'])->where('idempotency_key', $idempotencyKey)->first();

        if ($receipt === null) {
            return null;
        }

        if ($receipt->idempotency_hash !== $fingerprint) {
            throw InvalidPurchase::idempotencyConflict();
        }

        $order = $receipt->order_id === null ? null : Order::query()->with('lines')->find($receipt->order_id);

        return new ReceiptOutcome($receipt->toData(), true, $order);
    }

    /**
     * @param  array{supplier_id: int|null, supplier_name: string|null, order_id: int|null, location_id: int, currency: string, totals: array{net: Money, vat: Money, gross: Money}, note: string|null, delivery_note_number: string|null, delivery_note_override_reason: string|null, idempotency_key: string|null, idempotency_hash: string|null, actor_id: int|null}  $header
     * @param  list<array{product_id: int, order_line_id?: int|null, description: string, quantity: string, unit_cost_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>  $lines
     */
    public function persist(Connection $connection, array $header, array $lines): Receipt
    {
        $receipt = Receipt::query()->create([
            'supplier_id' => $header['supplier_id'],
            'supplier_name' => $header['supplier_name'],
            'order_id' => $header['order_id'],
            'location_id' => $header['location_id'],
            'currency_code' => $header['currency'],
            'net_total' => $header['totals']['net']->minorAmount(),
            'vat_total' => $header['totals']['vat']->minorAmount(),
            'gross_total' => $header['totals']['gross']->minorAmount(),
            'note' => $header['note'],
            'delivery_note_number' => $header['delivery_note_number'],
            'delivery_note_override_reason' => $header['delivery_note_override_reason'],
            'idempotency_key' => $header['idempotency_key'],
            'idempotency_hash' => $header['idempotency_hash'],
            'actor_id' => $header['actor_id'],
            'received_at' => now(),
        ]);

        foreach ($lines as $line) {
            ReceiptLine::query()->create([
                'receipt_id' => $receipt->id,
                'order_line_id' => $line['order_line_id'] ?? null,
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

        foreach ($lines as $line) {
            $this->ledger->record(new StockMovementInput(
                locationId: $header['location_id'],
                productId: $line['product_id'],
                quantity: $line['quantity'],
                reason: StockMovementReason::Receipt,
                note: 'Purchase receipt #'.$receipt->id,
                actorId: $header['actor_id'],
                sourceType: self::SOURCE_TYPE,
                sourceId: $receipt->id,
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
            orderId: $receipt->order_id,
            deliveryNoteOverrideReason: $receipt->delivery_note_override_reason,
        )));

        return $receipt;
    }
}
