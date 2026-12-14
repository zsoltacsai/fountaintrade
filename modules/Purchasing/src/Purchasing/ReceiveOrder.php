<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class ReceiveOrder
{
    public function __construct(
        private PurchaseLinePreparer $preparer,
        private LocationDirectory $locations,
        private ReceiptStore $store,
        private OrderAnnouncer $announcer,
        private DeliveryNoteGuard $deliveryNotes,
    ) {}

    /**
     * @param  list<array{order_line_id: int, quantity: string}>  $lines
     */
    public function complete(Order $order, string $idempotencyKey, ?string $note, ?string $deliveryNoteNumber, ?int $actorId, array $lines, ?string $deliveryNoteOverrideReason = null): ReceiptOutcome
    {
        $requested = $this->requested($lines);
        $fingerprint = $this->store->fingerprint([
            'order_id' => $order->id,
            'note' => $note,
            'delivery_note_number' => $deliveryNoteNumber,
            'delivery_note_override_reason' => $deliveryNoteOverrideReason,
            'lines' => $requested,
        ]);

        $replayed = $this->store->replay($idempotencyKey, $fingerprint);

        if ($replayed !== null) {
            return $replayed;
        }

        $connection = DB::connection();

        try {
            return $connection->transaction(function () use ($connection, $order, $idempotencyKey, $fingerprint, $note, $deliveryNoteNumber, $deliveryNoteOverrideReason, $actorId, $requested): ReceiptOutcome {
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $replayed = $this->store->replay($idempotencyKey, $fingerprint);

                if ($replayed !== null) {
                    return $replayed;
                }

                $previous = $locked->status;

                if (! $previous->canReceive()) {
                    throw InvalidPurchase::invalidOrderTransition();
                }

                $location = $this->locations->find($locked->location_id);

                if ($location === null) {
                    throw InvalidPurchase::unknownLocation();
                }

                if (! $location->active) {
                    throw InvalidPurchase::inactiveLocation();
                }

                $orderLines = OrderLine::query()->where('order_id', $locked->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $products = $this->preparer->products(array_values(array_unique($orderLines->pluck('product_id')->all())));
                $prepared = [];
                $received = [];

                foreach ($requested as $orderLineId => $quantity) {
                    $line = $orderLines->get($orderLineId) ?? throw InvalidPurchase::unknownOrderLine();
                    $product = $products[$line->product_id] ?? throw InvalidPurchase::unknownProduct($line->description);

                    if (! $product->active) {
                        throw InvalidPurchase::inactiveProduct($product->sku);
                    }

                    $remaining = Quantity::thousandths($line->quantity) - Quantity::thousandths($line->received_quantity);
                    $incoming = Quantity::thousandths($quantity);

                    if ($incoming > $remaining) {
                        throw InvalidPurchase::overReceipt();
                    }

                    $breakdown = $this->preparer->price(Money::ofMinor($line->unit_cost_net, $locked->currency_code), $quantity, $line->vat_rate_basis_points);
                    $prepared[] = [
                        'product_id' => $line->product_id,
                        'order_line_id' => $line->id,
                        'description' => $line->description,
                        'quantity' => $quantity,
                        'unit_cost_net' => Money::ofMinor($line->unit_cost_net, $locked->currency_code),
                        'vat_rate_bp' => $line->vat_rate_basis_points,
                        'net' => $breakdown->net,
                        'vat' => $breakdown->vat,
                        'gross' => $breakdown->gross,
                    ];
                    $received[$line->id] = Quantity::thousandths($line->received_quantity) + $incoming;
                }

                $this->deliveryNotes->lock($locked->supplier_id, $deliveryNoteNumber);
                $override = $this->deliveryNotes->overrideReason($locked->supplier_id, $deliveryNoteNumber, $deliveryNoteOverrideReason);
                $totals = $this->preparer->totals($prepared, $locked->currency_code);
                $receipt = $this->store->persist($connection, [
                    'supplier_id' => $locked->supplier_id,
                    'supplier_name' => $locked->supplier_name,
                    'order_id' => $locked->id,
                    'location_id' => $locked->location_id,
                    'currency' => $locked->currency_code,
                    'totals' => $totals,
                    'note' => $note,
                    'delivery_note_number' => $deliveryNoteNumber,
                    'delivery_note_override_reason' => $override,
                    'idempotency_key' => $idempotencyKey,
                    'idempotency_hash' => $fingerprint,
                    'actor_id' => $actorId,
                ], $prepared);

                $complete = true;

                foreach ($orderLines as $line) {
                    $total = $received[$line->id] ?? Quantity::thousandths($line->received_quantity);

                    if (isset($received[$line->id])) {
                        $line->update(['received_quantity' => Quantity::format($total)]);
                    }

                    $complete = $complete && $total >= Quantity::thousandths($line->quantity);
                }

                $next = $complete ? OrderStatus::Received : OrderStatus::PartiallyReceived;

                if ($next !== $previous) {
                    $locked->update(['status' => $next]);
                    $this->announcer->announce(
                        $connection,
                        $locked,
                        $complete ? PurchaseOrderChanged::RECEIVED : PurchaseOrderChanged::PARTIALLY_RECEIVED,
                        $previous,
                        $actorId,
                    );
                }

                return new ReceiptOutcome($receipt->load('lines')->toData(), false, $locked->load('lines'));
            }, TransactionAttempts::CONCURRENT_WRITE);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->store->replay($idempotencyKey, $fingerprint) ?? throw $exception;
        }
    }

    /**
     * @param  list<array{order_line_id: int, quantity: string}>  $lines
     * @return array<int, string>
     */
    private function requested(array $lines): array
    {
        if ($lines === []) {
            throw InvalidPurchase::emptyLines();
        }

        $requested = [];

        foreach ($lines as $line) {
            $quantity = str_replace(',', '.', trim($line['quantity']));

            if (
                $line['order_line_id'] < 1
                || isset($requested[$line['order_line_id']])
                || preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $quantity) !== 1
                || Quantity::thousandths($quantity) <= 0
            ) {
                throw InvalidPurchase::invalidLine();
            }

            $requested[$line['order_line_id']] = Quantity::format(Quantity::thousandths($quantity));
        }

        ksort($requested);

        return $requested;
    }
}
