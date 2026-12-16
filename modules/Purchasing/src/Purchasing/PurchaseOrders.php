<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Contracts\SupplierData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Models\Supplier;
use Illuminate\Support\Facades\DB;

final readonly class PurchaseOrders
{
    public function __construct(
        private PurchaseLinePreparer $preparer,
        private SupplierDirectory $suppliers,
        private LocationDirectory $locations,
        private OrderNumbers $numbers,
        private OrderAnnouncer $announcer,
    ) {}

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     */
    public function create(int $supplierId, int $locationId, ?string $expectedOn, ?string $note, ?int $actorId, array $lines): Order
    {
        $currency = $this->preparer->currencyCode();
        $prepared = $this->preparer->prepare($lines, $currency);
        $totals = $this->preparer->totals($prepared, $currency);
        $connection = DB::connection();

        $order = $connection->transaction(function () use ($connection, $supplierId, $locationId, $expectedOn, $note, $actorId, $prepared, $totals, $currency): Order {
            $supplier = $this->activeSupplier($supplierId);
            $this->activeLocation($locationId);

            $order = Order::query()->create([
                'number' => $this->numbers->next(),
                'status' => OrderStatus::Draft,
                'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
                'location_id' => $locationId,
                'currency_code' => $currency,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'expected_on' => $expectedOn,
                'note' => $note,
                'actor_id' => $actorId,
            ]);

            $this->writeLines($order, $prepared);
            $this->announcer->announce($connection, $order, PurchaseOrderChanged::CREATED, null, $actorId);

            return $order;
        }, TransactionAttempts::CONCURRENT_WRITE);

        return $order->load('lines');
    }

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     */
    public function update(Order $order, int $supplierId, int $locationId, ?string $expectedOn, ?string $note, ?int $actorId, array $lines): Order
    {
        $this->assertEditable($order->status);

        $currency = $this->preparer->currencyCode();
        $prepared = $this->preparer->prepare($lines, $currency);
        $totals = $this->preparer->totals($prepared, $currency);
        $connection = DB::connection();

        $updated = $connection->transaction(function () use ($connection, $order, $supplierId, $locationId, $expectedOn, $note, $actorId, $prepared, $totals): Order {
            $locked = $this->lock($order);
            $this->assertEditable($locked->status);
            $supplier = $this->activeSupplier($supplierId);
            $this->activeLocation($locationId);

            $locked->update([
                'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
                'location_id' => $locationId,
                'net_total' => $totals['net']->minorAmount(),
                'vat_total' => $totals['vat']->minorAmount(),
                'gross_total' => $totals['gross']->minorAmount(),
                'expected_on' => $expectedOn,
                'note' => $note,
            ]);

            OrderLine::query()->where('order_id', $locked->id)->delete();
            $this->writeLines($locked, $prepared);
            $this->announcer->announce($connection, $locked, PurchaseOrderChanged::UPDATED, OrderStatus::Draft, $actorId);

            return $locked;
        }, TransactionAttempts::CONCURRENT_WRITE);

        return $updated->load('lines');
    }

    public function place(Order $order, ?int $actorId): Order
    {
        $connection = DB::connection();

        $placed = $connection->transaction(function () use ($connection, $order, $actorId): Order {
            $locked = $this->lock($order);

            if ($locked->status === OrderStatus::Ordered) {
                return $locked;
            }

            $this->assertTransition($locked->status, OrderStatus::Ordered);
            $supplier = $this->activeSupplier($locked->supplier_id ?? 0);
            $this->activeLocation($locked->location_id);
            $this->assertProductsActive($locked);

            $locked->update([
                'status' => OrderStatus::Ordered,
                'supplier_name' => $supplier->name,
                'placed_at' => now(),
            ]);

            $this->announcer->announce($connection, $locked, PurchaseOrderChanged::PLACED, OrderStatus::Draft, $actorId);

            return $locked;
        }, TransactionAttempts::CONCURRENT_WRITE);

        return $placed->load('lines');
    }

    public function cancel(Order $order, ?int $actorId): Order
    {
        $connection = DB::connection();

        $cancelled = $connection->transaction(function () use ($connection, $order, $actorId): Order {
            $locked = $this->lock($order);

            if ($locked->status === OrderStatus::Cancelled) {
                return $locked;
            }

            $this->assertTransition($locked->status, OrderStatus::Cancelled);
            $previous = $locked->status;

            $locked->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

            $this->announcer->announce($connection, $locked, PurchaseOrderChanged::CANCELLED, $previous, $actorId);

            return $locked;
        });

        return $cancelled->load('lines');
    }

    public function closeShort(Order $order, string $reason, ?int $actorId): Order
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw InvalidPurchase::closeReasonRequired();
        }

        $connection = DB::connection();

        $closed = $connection->transaction(function () use ($connection, $order, $reason, $actorId): Order {
            $locked = $this->lock($order);

            if ($locked->status === OrderStatus::ClosedShort) {
                return $locked;
            }

            $this->assertTransition($locked->status, OrderStatus::ClosedShort);
            $previous = $locked->status;

            $locked->update([
                'status' => OrderStatus::ClosedShort,
                'closed_at' => now(),
                'closed_by' => $actorId,
                'close_reason' => $reason,
            ]);

            $this->announcer->announce($connection, $locked, PurchaseOrderChanged::CLOSED_SHORT, $previous, $actorId, $reason);

            return $locked;
        });

        return $closed->load('lines');
    }

    private function lock(Order $order): Order
    {
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function assertEditable(OrderStatus $status): void
    {
        if (! $status->isEditable()) {
            throw InvalidPurchase::orderNotEditable();
        }
    }

    private function assertTransition(OrderStatus $from, OrderStatus $to): void
    {
        if (! $from->canTransitionTo($to)) {
            throw InvalidPurchase::invalidOrderTransition();
        }
    }

    private function activeSupplier(int $supplierId): SupplierData
    {
        if ($supplierId > 0) {
            Supplier::query()->whereKey($supplierId)->lockForUpdate()->value('id');
        }

        $supplier = $supplierId > 0 ? $this->suppliers->find($supplierId) : null;

        if ($supplier === null) {
            throw InvalidPurchase::unknownSupplier();
        }

        if (! $supplier->active) {
            throw InvalidPurchase::inactiveSupplier();
        }

        return $supplier;
    }

    private function activeLocation(int $locationId): void
    {
        $location = $this->locations->find($locationId);

        if ($location === null) {
            throw InvalidPurchase::unknownLocation();
        }

        if (! $location->active) {
            throw InvalidPurchase::inactiveLocation();
        }
    }

    private function assertProductsActive(Order $order): void
    {
        $lines = OrderLine::query()->where('order_id', $order->id)->get(['product_id', 'description']);
        $products = $this->preparer->products(array_values(array_unique($lines->pluck('product_id')->all())));

        foreach ($lines as $line) {
            $product = $products[$line->product_id] ?? null;

            if ($product === null) {
                throw InvalidPurchase::unknownProduct($line->description);
            }

            if (! $product->active) {
                throw InvalidPurchase::inactiveProduct($product->sku);
            }
        }
    }

    /**
     * @param  list<array{product_id: int, description: string, quantity: string, unit_cost_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>  $prepared
     */
    private function writeLines(Order $order, array $prepared): void
    {
        $now = now();

        OrderLine::query()->insert(array_map(static fn (array $line): array => [
            'tenant_id' => $order->tenant_id,
            'order_id' => $order->id,
            'product_id' => $line['product_id'],
            'description' => $line['description'],
            'quantity' => $line['quantity'],
            'unit_cost_net' => $line['unit_cost_net']->minorAmount(),
            'vat_rate_basis_points' => $line['vat_rate_bp'],
            'net_total' => $line['net']->minorAmount(),
            'vat_total' => $line['vat']->minorAmount(),
            'gross_total' => $line['gross']->minorAmount(),
            'created_at' => $now,
            'updated_at' => $now,
        ], $prepared));
    }
}
