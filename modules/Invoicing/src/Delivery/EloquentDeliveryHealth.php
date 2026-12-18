<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Operations\DeliveryHealth;
use FountainTrade\Invoicing\Contracts\Operations\DeliveryHealthReport;
use FountainTrade\Invoicing\Contracts\Operations\TenantDeliveryHealth;
use Illuminate\Support\Facades\DB;

final readonly class EloquentDeliveryHealth implements DeliveryHealth
{
    private const int MAX_TENANTS = 200;

    public function report(CarbonImmutable $since): DeliveryHealthReport
    {
        $handedOver = [
            DeliveryStatus::Sent->value,
            DeliveryStatus::Delayed->value,
            DeliveryStatus::Delivered->value,
            DeliveryStatus::Bounced->value,
            DeliveryStatus::Complained->value,
        ];

        $rows = DB::table('invoicingmail_deliveries')
            ->where('queued_at', '>=', $since)
            ->whereIn('status', $handedOver)
            ->selectRaw('tenant_id, status, count(*) as total')
            ->groupBy('tenant_id', 'status')
            ->get();

        $perTenant = [];
        $totals = ['handed' => 0, 'delivered' => 0, 'bounced' => 0, 'complained' => 0];

        foreach ($rows as $row) {
            $tenantId = (int) $row->tenant_id;
            $count = (int) $row->total;
            $perTenant[$tenantId] ??= ['handed' => 0, 'bounced' => 0, 'complained' => 0];
            $perTenant[$tenantId]['handed'] += $count;
            $totals['handed'] += $count;

            if ($row->status === DeliveryStatus::Delivered->value) {
                $totals['delivered'] += $count;
            }

            if ($row->status === DeliveryStatus::Bounced->value) {
                $perTenant[$tenantId]['bounced'] += $count;
                $totals['bounced'] += $count;
            }

            if ($row->status === DeliveryStatus::Complained->value) {
                $perTenant[$tenantId]['complained'] += $count;
                $totals['complained'] += $count;
            }
        }

        $problem = array_filter($perTenant, static fn (array $tenant): bool => $tenant['bounced'] + $tenant['complained'] > 0);
        uasort($problem, static fn (array $a, array $b): int => ($b['bounced'] + $b['complained']) <=> ($a['bounced'] + $a['complained']));

        $tenants = [];

        foreach (array_slice($problem, 0, self::MAX_TENANTS, true) as $tenantId => $tenant) {
            $tenants[] = new TenantDeliveryHealth($tenantId, $tenant['handed'], $tenant['bounced'], $tenant['complained']);
        }

        return new DeliveryHealthReport($totals['handed'], $totals['delivered'], $totals['bounced'], $totals['complained'], $tenants);
    }
}
