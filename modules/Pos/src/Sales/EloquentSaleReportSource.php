<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\SaleDailyTotals;
use FountainTrade\Pos\Contracts\SaleProductTotals;
use FountainTrade\Pos\Contracts\SaleReportSource;
use FountainTrade\Pos\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final readonly class EloquentSaleReportSource implements SaleReportSource
{
    public function dailyTotals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->inPeriod(Sale::query(), $from, $to)
            ->toBase()
            ->selectRaw('DATE(pos_sales.completed_at) AS sale_date')
            ->selectRaw('COUNT(*) AS sale_count')
            ->selectRaw('SUM(pos_sales.net_total) AS net_total')
            ->selectRaw('SUM(pos_sales.vat_total) AS vat_total')
            ->selectRaw('SUM(pos_sales.gross_total) AS gross_total')
            ->groupByRaw('DATE(pos_sales.completed_at)')
            ->orderByRaw('DATE(pos_sales.completed_at)')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $totals[] = new SaleDailyTotals(
                (string) $row->sale_date,
                (int) $row->sale_count,
                (int) $row->net_total,
                (int) $row->vat_total,
                (int) $row->gross_total,
            );
        }

        return $totals;
    }

    public function productTotals(CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        $query = $this->inPeriod(Sale::query(), $from, $to)
            ->toBase()
            ->join('pos_sale_lines', static function (JoinClause $join): void {
                $join->on('pos_sale_lines.sale_id', '=', 'pos_sales.id')
                    ->on('pos_sale_lines.tenant_id', '=', 'pos_sales.tenant_id');
            })
            ->selectRaw('MIN(pos_sale_lines.description) AS description')
            ->selectRaw('SUM(pos_sale_lines.quantity) AS quantity')
            ->selectRaw('SUM(pos_sale_lines.net_total) AS net_total')
            ->selectRaw('SUM(pos_sale_lines.gross_total) AS gross_total')
            ->groupByRaw($this->exactDescription());

        foreach ($query->cursor() as $row) {
            yield new SaleProductTotals(
                (string) $row->description,
                (string) $row->quantity,
                (int) $row->net_total,
                (int) $row->gross_total,
            );
        }
    }

    /**
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    private function inPeriod(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query->whereBetween('pos_sales.completed_at', [$this->storedBound($from->startOfDay()), $this->storedBound($to->endOfDay())]);
    }

    private function exactDescription(): string
    {
        return (new Sale)->getConnection()->getDriverName() === 'sqlite'
            ? 'pos_sale_lines.description'
            : 'BINARY pos_sale_lines.description';
    }

    private function storedBound(CarbonImmutable $bound): CarbonImmutable
    {
        return $bound->setTimezone((string) config('app.timezone'));
    }
}
