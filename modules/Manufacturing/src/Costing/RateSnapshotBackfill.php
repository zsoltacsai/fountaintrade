<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

use Illuminate\Support\Facades\DB;

final class RateSnapshotBackfill
{
    private const array OPEN_STATUSES = ['released', 'in_progress', 'partially_completed'];

    public static function run(): int
    {
        $updated = 0;

        DB::table('manufacturing_orders')
            ->whereIn('status', self::OPEN_STATUSES)
            ->whereNull('labor_rate_snapshot')
            ->whereNotExists(static fn ($query) => $query->selectRaw('1')->from('manufacturing_completions')->whereColumn('manufacturing_completions.order_id', 'manufacturing_orders.id'))
            ->orderBy('id')
            ->select(['id', 'tenant_id'])
            ->each(static function (object $order) use (&$updated): void {
                $rates = DB::table('manufacturing_settings')->where('tenant_id', $order->tenant_id)->first(['labor_rate_per_hour', 'overhead_rate_per_hour']);

                $updated += DB::table('manufacturing_orders')->where('id', $order->id)->update([
                    'labor_rate_snapshot' => (int) ($rates->labor_rate_per_hour ?? 0),
                    'overhead_rate_snapshot' => (int) ($rates->overhead_rate_per_hour ?? 0),
                ]);
            });

        return $updated;
    }
}
