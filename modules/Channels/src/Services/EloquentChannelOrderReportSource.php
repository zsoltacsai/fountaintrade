<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ChannelOrderReportSource;
use FountainTrade\Channels\Contracts\OrderReportRow;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;

final readonly class EloquentChannelOrderReportSource implements ChannelOrderReportSource
{
    public function __construct(private ChannelsGate $gate) {}

    public function approvedBetween(CarbonImmutable $from, CarbonImmutable $to, int $limit = self::MAX_ROWS): array
    {
        $this->gate->authorize(OrderIngest::FLAG, 'channels.orders.view');

        return array_values(Order::query()
            ->whereIn('connection_id', Connection::query()->select('id'))
            ->where('status', Order::APPROVED)
            ->whereBetween('approved_at', [$from, $to])
            ->orderBy('approved_at')
            ->orderBy('id')
            ->limit(max(1, min($limit, self::MAX_ROWS)))
            ->get()
            ->map(static fn (Order $order): OrderReportRow => new OrderReportRow(
                $order->id,
                $order->connection_id,
                $order->number,
                $order->status,
                $order->currency_code,
                $order->net_total,
                $order->tax_total,
                $order->gross_total,
                $order->placed_at,
                $order->approved_at,
            ))
            ->all());
    }
}
