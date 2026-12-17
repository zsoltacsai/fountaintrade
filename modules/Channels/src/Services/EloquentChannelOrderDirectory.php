<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelOrderDirectory;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OrderDetail;
use FountainTrade\Channels\Contracts\OrderLineSummary;
use FountainTrade\Channels\Contracts\OrderPage;
use FountainTrade\Channels\Contracts\OrderSummary;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OrderLine;

final readonly class EloquentChannelOrderDirectory implements ChannelOrderDirectory
{
    private const string PERMISSION = 'channels.orders.view';

    public function __construct(private ChannelsGate $gate) {}

    public function list(?string $status = null, ?string $number = null, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, int $page = 1, int $perPage = 25): OrderPage
    {
        $this->gate->authorize(OrderIngest::FLAG, self::PERMISSION);

        $page = max(1, $page);
        $perPage = max(1, min($perPage, self::MAX_PER_PAGE));
        $query = Order::query()
            ->whereIn('connection_id', Connection::query()->select('id'))
            ->when($status !== null && $status !== '', static fn ($query) => $query->where('status', mb_substr((string) $status, 0, 16)))
            ->when($number !== null && $number !== '', static fn ($query) => $query->where('number', mb_substr((string) $number, 0, 64)))
            ->when($from !== null, static fn ($query) => $query->where('placed_at', '>=', $from))
            ->when($to !== null, static fn ($query) => $query->where('placed_at', '<=', $to));

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('placed_at')->orderByDesc('id')->forPage($page, $perPage)->get();

        return new OrderPage(array_values($rows->map(fn (Order $order): OrderSummary => $this->summary($order))->all()), $total, $page, $perPage);
    }

    public function find(int $id, ?int $connectionId = null): OrderDetail
    {
        $this->gate->authorize(OrderIngest::FLAG, self::PERMISSION);

        $order = Order::query()
            ->whereKey($id)
            ->whereIn('connection_id', Connection::query()->select('id'))
            ->when($connectionId !== null, static fn ($query) => $query->where('connection_id', $connectionId))
            ->first() ?? throw InvalidChannelOperation::because('order_not_found');
        $lines = OrderLine::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->orderBy('id')->get();

        return new OrderDetail(
            $this->summary($order),
            $order->net_total,
            $order->tax_total,
            $order->shipping_gross,
            $order->version,
            array_values($lines->map(static fn (OrderLine $line): OrderLineSummary => new OrderLineSummary($line->kind, $line->sku, $line->name, (string) $line->quantity, $line->line_gross, $line->vat_rate_basis_points, $line->product_id))->all()),
            array_map(static fn (mixed $value): string => (string) $value, $order->buyer ?? []),
            $order->buyer_note,
            $order->payment_method_title,
            $order->customer_id,
            $order->invoice_id,
        );
    }

    private function summary(Order $order): OrderSummary
    {
        return new OrderSummary(
            $order->id,
            $order->connection_id,
            $order->number,
            $order->status,
            $order->external_status,
            $order->currency_code,
            $order->gross_total,
            $order->attention ?? [],
            (bool) $order->changed_after_approval,
            $order->placed_at,
        );
    }
}
