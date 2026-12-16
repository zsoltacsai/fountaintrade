<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Events\ChannelOrderApproved;
use FountainTrade\Channels\Events\ChannelOrderRejected;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OrderLine;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

final readonly class OrderApprovals
{
    public const string PERMISSION = 'channels.orders.approve';

    public const string SOURCE_TYPE = 'channels_order';

    public const int MAX_BATCH = 50;

    public const int MAX_REASON = 500;

    public function __construct(
        private ChannelsGate $gate,
        private StockLedger $ledger,
        private OpenOrderMarker $marker,
    ) {}

    /**
     * @throws InvalidChannelOperation
     */
    public function approve(int $orderId, string $operationKey, ?int $connectionId = null): OrderApprovalResult
    {
        $this->gate->authorize(OrderIngest::FLAG, self::PERMISSION);
        $this->assertKey($operationKey);

        try {
            [$result, $event] = DB::transaction(fn (): array => $this->approveLocked($orderId, $operationKey, $connectionId));
        } catch (OrderStockShortage $shortage) {
            return new OrderApprovalResult($orderId, Order::RECEIVED, shortages: $shortage->shortages);
        }

        if ($event !== null) {
            $this->marker->mark($event->tenantId, $event->productIds);
            Event::dispatch($event);
        }

        return $result;
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function reject(int $orderId, string $reason, string $operationKey, ?int $connectionId = null): OrderApprovalResult
    {
        $this->gate->authorize(OrderIngest::FLAG, self::PERMISSION);
        $this->assertKey($operationKey);

        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > self::MAX_REASON) {
            throw InvalidChannelOperation::because('reject_reason_required');
        }

        [$result, $event, $products] = DB::transaction(fn (): array => $this->rejectLocked($orderId, $reason, $operationKey, $connectionId));

        if ($event !== null) {
            $this->marker->mark($event->tenantId, $products);
            Event::dispatch($event);
        }

        return $result;
    }

    /**
     * @param  list<int>  $orderIds
     * @return array<int, OrderApprovalResult|string>
     *
     * @throws InvalidChannelOperation
     */
    public function approveMany(array $orderIds, string $operationKey, ?int $connectionId = null): array
    {
        $this->gate->authorize(OrderIngest::FLAG, self::PERMISSION);
        $this->assertKey($operationKey);

        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));

        if ($orderIds === [] || count($orderIds) > self::MAX_BATCH) {
            throw InvalidChannelOperation::because('invalid_batch');
        }

        $results = [];

        foreach ($orderIds as $orderId) {
            try {
                $results[$orderId] = $this->approve($orderId, substr(hash('sha256', $operationKey.'|'.$orderId), 0, 64), $connectionId);
            } catch (InvalidChannelOperation $exception) {
                $results[$orderId] = $exception->reason;
            }
        }

        return $results;
    }

    /**
     * @return array{0: OrderApprovalResult, 1: ChannelOrderApproved|null}
     */
    private function approveLocked(int $orderId, string $operationKey, ?int $connectionId): array
    {
        $order = $this->lock($orderId, $connectionId);

        if ($order->operation_key === $operationKey) {
            if ($order->status !== Order::APPROVED) {
                throw InvalidChannelOperation::because('operation_key_conflict');
            }

            return [new OrderApprovalResult($order->id, Order::APPROVED, true, $this->movementIds($order)), null];
        }

        $this->assertKeyFree($order, $operationKey);

        if ($order->status !== Order::RECEIVED) {
            throw InvalidChannelOperation::because('order_not_approvable');
        }

        $connection = Connection::query()->find($order->connection_id) ?? throw InvalidChannelOperation::because('connection_not_found');
        $locationId = $this->fulfilmentLocation($connection);
        $lines = $this->stockLines($order);
        $this->assertConsistent($order);
        $this->assertCovered($locationId, $lines);

        $actor = Auth::id() === null ? null : (int) Auth::id();
        $movementIds = [];

        foreach ($lines as $line) {
            $movementIds[] = $this->record($locationId, $line, $order, $actor);
        }

        $now = CarbonImmutable::now();

        $this->save($order, [
            'status' => Order::APPROVED,
            'approved_by' => $actor,
            'approved_at' => $now,
            'operation_key' => $operationKey,
            'fulfilment_location_id' => $locationId,
            'changed_after_approval' => false,
        ]);

        $productIds = array_values(array_unique(array_map(static fn (OrderLine $line): int => (int) $line->product_id, $lines)));

        return [
            new OrderApprovalResult($order->id, Order::APPROVED, false, $movementIds),
            new ChannelOrderApproved($order->tenant_id, $order->connection_id, $order->id, $locationId, $productIds, $actor, $now),
        ];
    }

    /**
     * @return array{0: OrderApprovalResult, 1: ChannelOrderRejected|null, 2: list<int>}
     */
    private function rejectLocked(int $orderId, string $reason, string $operationKey, ?int $connectionId): array
    {
        $order = $this->lock($orderId, $connectionId);

        if ($order->operation_key === $operationKey) {
            if ($order->status !== Order::REJECTED) {
                throw InvalidChannelOperation::because('operation_key_conflict');
            }

            return [new OrderApprovalResult($order->id, Order::REJECTED, true), null, []];
        }

        $this->assertKeyFree($order, $operationKey);

        if (! in_array($order->status, [Order::RECEIVED, Order::NEEDS_ATTENTION], true)) {
            throw InvalidChannelOperation::because('order_not_rejectable');
        }

        $products = array_values(array_map('intval', OrderLine::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->whereNotNull('product_id')->pluck('product_id')->unique()->all()));
        $actor = Auth::id() === null ? null : (int) Auth::id();
        $now = CarbonImmutable::now();

        $this->save($order, [
            'status' => Order::REJECTED,
            'attention' => null,
            'rejected_by' => $actor,
            'rejected_at' => $now,
            'reject_reason' => $reason,
            'operation_key' => $operationKey,
        ]);

        return [
            new OrderApprovalResult($order->id, Order::REJECTED),
            new ChannelOrderRejected($order->tenant_id, $order->connection_id, $order->id, $actor, $now),
            $products,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(Order $order, array $attributes): void
    {
        try {
            $order->forceFill($attributes)->save();
        } catch (UniqueConstraintViolationException) {
            throw InvalidChannelOperation::because('operation_key_conflict');
        }
    }

    private function lock(int $orderId, ?int $connectionId): Order
    {
        return Order::query()
            ->whereKey($orderId)
            ->whereIn('connection_id', Connection::query()->select('id'))
            ->when($connectionId !== null, static fn ($query) => $query->where('connection_id', $connectionId))
            ->lockForUpdate()
            ->first() ?? throw InvalidChannelOperation::because('order_not_found');
    }

    private function assertKey(string $operationKey): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{8,64}$/', $operationKey) !== 1) {
            throw InvalidChannelOperation::because('invalid_operation_key');
        }
    }

    private function assertKeyFree(Order $order, string $operationKey): void
    {
        if (Order::query()->where('operation_key', $operationKey)->whereKeyNot($order->id)->exists()) {
            throw InvalidChannelOperation::because('operation_key_conflict');
        }
    }

    private function fulfilmentLocation(Connection $connection): int
    {
        if ($connection->fulfilment_location_id !== null) {
            return (int) $connection->fulfilment_location_id;
        }

        $locations = DB::table('channels_connection_locations')
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->pluck('location_id')
            ->all();

        if (count($locations) !== 1) {
            throw InvalidChannelOperation::because('fulfilment_location_missing');
        }

        return (int) $locations[0];
    }

    /**
     * @return list<OrderLine>
     */
    private function stockLines(Order $order): array
    {
        $lines = OrderLine::query()
            ->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)
            ->where('kind', 'product')
            ->orderBy('product_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->all();

        if ($lines === []) {
            throw InvalidChannelOperation::because('order_not_approvable');
        }

        foreach ($lines as $line) {
            if ($line->product_id === null || ! OrderQuantity::isValid((string) $line->quantity)) {
                throw InvalidChannelOperation::because('order_not_approvable');
            }
        }

        return array_values($lines);
    }

    private function assertConsistent(Order $order): void
    {
        $sums = OrderLine::query()
            ->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)
            ->toBase()
            ->selectRaw('COALESCE(SUM(line_net), 0) as net, COALESCE(SUM(line_tax), 0) as tax, COALESCE(SUM(line_gross), 0) as gross')
            ->first();

        $shippingNet = $order->net_total - (int) $sums->net;
        $shippingTax = $order->tax_total - (int) $sums->tax;

        if ((int) $sums->gross + $order->shipping_gross !== $order->gross_total || $shippingNet < 0 || $shippingTax < 0 || $shippingNet + $shippingTax !== $order->shipping_gross) {
            throw InvalidChannelOperation::because('order_not_approvable');
        }
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    private function assertCovered(int $locationId, array $lines): void
    {
        $requested = [];

        foreach ($lines as $line) {
            $productId = (int) $line->product_id;
            $requested[$productId] = ($requested[$productId] ?? BigDecimal::zero())->plus(BigDecimal::of((string) $line->quantity));
        }

        $shortages = [];

        foreach ($requested as $productId => $quantity) {
            $available = BigDecimal::of($this->ledger->level($locationId, $productId)->quantity ?? '0');

            if ($available->isLessThan($quantity)) {
                $shortages[] = new OrderShortage($productId, $this->plain($quantity), $this->plain($available));
            }
        }

        if ($shortages !== []) {
            throw new OrderStockShortage($shortages);
        }
    }

    private function plain(BigDecimal $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    private function record(int $locationId, OrderLine $line, Order $order, ?int $actor): int
    {
        try {
            $movement = $this->ledger->record(new StockMovementInput(
                locationId: $locationId,
                productId: (int) $line->product_id,
                quantity: (string) BigDecimal::of((string) $line->quantity)->negated()->toScale(3, RoundingMode::Down),
                reason: StockMovementReason::ChannelSale,
                actorId: $actor,
                sourceType: self::SOURCE_TYPE,
                sourceId: $order->id,
            ));
        } catch (InsufficientStock) {
            throw new OrderStockShortage([new OrderShortage((int) $line->product_id, (string) $line->quantity, '0')]);
        } catch (InactiveLocation) {
            throw InvalidChannelOperation::because('invalid_location');
        } catch (InvalidStockMovement|ProductNotInCatalog|StockQuantityOverflow) {
            throw InvalidChannelOperation::because('order_not_approvable');
        }

        $line->forceFill(['stock_movement_id' => $movement->id])->save();

        return $movement->id;
    }

    /**
     * @return list<int>
     */
    private function movementIds(Order $order): array
    {
        return array_values(array_map('intval', OrderLine::query()
            ->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)
            ->whereNotNull('stock_movement_id')
            ->orderBy('id')
            ->pluck('stock_movement_id')
            ->all()));
    }
}
