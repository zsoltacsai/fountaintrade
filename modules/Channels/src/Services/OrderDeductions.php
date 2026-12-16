<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OrderLine;
use Illuminate\Support\Facades\DB;

final readonly class OrderDeductions implements OpenOrderDeductions
{
    public function quantitiesFor(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = OrderLine::query()
            ->join('channels_orders', static function ($join): void {
                $join->on('channels_orders.id', '=', 'channels_order_lines.order_id')
                    ->on('channels_orders.tenant_id', '=', 'channels_order_lines.tenant_id');
            })
            ->where('channels_orders.status', Order::RECEIVED)
            ->where('channels_order_lines.kind', 'product')
            ->where('channels_order_lines.quantity', '>', 0)
            ->whereIn('channels_order_lines.product_id', $productIds)
            ->groupBy('channels_order_lines.product_id')
            ->select('channels_order_lines.product_id', DB::raw('SUM(channels_order_lines.quantity) as total'))
            ->toBase()
            ->get();

        $quantities = [];

        foreach ($rows as $row) {
            $total = (string) $row->total;
            $quantities[(int) $row->product_id] = str_contains($total, '.') ? rtrim(rtrim($total, '0'), '.') : $total;
        }

        return $quantities;
    }
}
