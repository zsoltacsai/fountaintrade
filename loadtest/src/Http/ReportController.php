<?php

declare(strict_types=1);

namespace LoadTest\Http;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ReportController
{
    public function __construct(private ConnectionInterface $db) {}

    public function daily(Request $request): JsonResponse
    {
        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $from = CarbonImmutable::createFromFormat('Y-m-d', (string) $validated['date'])?->startOfDay() ?? CarbonImmutable::today();
        $tenantId = ResolveTenant::tenantOf($request);
        $range = [$from->toDateTimeString(), $from->addDay()->toDateTimeString()];

        $hours = $this->db->table('lt_sales')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $range[0])
            ->where('created_at', '<', $range[1])
            ->groupByRaw('HOUR(created_at), payment_method')
            ->orderByRaw('HOUR(created_at)')
            ->selectRaw('HOUR(created_at) AS hour, payment_method, COUNT(*) AS sales, SUM(total) AS total, SUM(vat_total) AS vat_total')
            ->get();

        $vat = $this->db->table('lt_sales')
            ->join('lt_sale_items', function ($join): void {
                $join->on('lt_sale_items.sale_id', '=', 'lt_sales.id')
                    ->on('lt_sale_items.tenant_id', '=', 'lt_sales.tenant_id');
            })
            ->where('lt_sales.tenant_id', $tenantId)
            ->where('lt_sales.created_at', '>=', $range[0])
            ->where('lt_sales.created_at', '<', $range[1])
            ->groupBy('lt_sale_items.vat_rate')
            ->selectRaw('lt_sale_items.vat_rate, SUM(lt_sale_items.line_total) AS gross, SUM(lt_sale_items.vat_amount) AS vat')
            ->get();

        return new JsonResponse(['date' => $from->toDateString(), 'hours' => $hours, 'vat' => $vat]);
    }

    public function monthly(Request $request): JsonResponse
    {
        $validated = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $from = CarbonImmutable::createFromFormat('Y-m', (string) $validated['month'])?->startOfMonth() ?? CarbonImmutable::today()->startOfMonth();
        $tenantId = ResolveTenant::tenantOf($request);
        $range = [$from->toDateTimeString(), $from->addMonth()->toDateTimeString()];

        $days = $this->db->table('lt_sales')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $range[0])
            ->where('created_at', '<', $range[1])
            ->groupByRaw('DATE(created_at)')
            ->orderByRaw('DATE(created_at)')
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS sales, SUM(total) AS total, SUM(vat_total) AS vat_total')
            ->get();

        $ranked = $this->db->table('lt_sales')
            ->join('lt_sale_items', function ($join): void {
                $join->on('lt_sale_items.sale_id', '=', 'lt_sales.id')
                    ->on('lt_sale_items.tenant_id', '=', 'lt_sales.tenant_id');
            })
            ->where('lt_sales.tenant_id', $tenantId)
            ->where('lt_sales.created_at', '>=', $range[0])
            ->where('lt_sales.created_at', '<', $range[1])
            ->groupBy('lt_sale_items.product_id')
            ->orderByDesc('revenue')
            ->limit(10)
            ->selectRaw('lt_sale_items.product_id, SUM(lt_sale_items.quantity) AS quantity, SUM(lt_sale_items.line_total) AS revenue');

        $topProducts = $this->db->table($ranked, 'ranked')
            ->join('lt_products', function ($join) use ($tenantId): void {
                $join->on('lt_products.id', '=', 'ranked.product_id')
                    ->where('lt_products.tenant_id', '=', $tenantId);
            })
            ->orderByDesc('ranked.revenue')
            ->get(['ranked.product_id', 'lt_products.name', 'ranked.quantity', 'ranked.revenue']);

        return new JsonResponse(['month' => $from->format('Y-m'), 'days' => $days, 'top_products' => $topProducts]);
    }
}
