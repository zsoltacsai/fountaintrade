<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\SaleDailyTotals;
use FountainTrade\Pos\Contracts\SaleProductTotals;
use FountainTrade\Pos\Contracts\SaleReportSource;
use FountainTrade\Pos\Contracts\SaleWindowTotals;
use FountainTrade\Pos\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;

final readonly class EloquentSaleReportSource implements SaleReportSource
{
    public function dailyTotals(CarbonImmutable $from, CarbonImmutable $to, int $utcOffsetSeconds): array
    {
        $shift = $utcOffsetSeconds - $this->storedBound($from)->getOffset();
        $isSqlite = (new Sale)->getConnection()->getDriverName() === 'sqlite';

        $rows = $this->inPeriod(Sale::query(), $from, $to)
            ->toBase()
            ->select('pos_sales.currency_code')
            ->selectRaw(
                $isSqlite ? 'date(pos_sales.completed_at, ?) AS sale_date' : 'DATE(DATE_ADD(pos_sales.completed_at, INTERVAL ? SECOND)) AS sale_date',
                [$isSqlite ? sprintf('%+d seconds', $shift) : $shift],
            )
            ->selectRaw('COUNT(*) AS sale_count')
            ->selectRaw('SUM(pos_sales.net_total) AS net_total')
            ->selectRaw('SUM(pos_sales.vat_total) AS vat_total')
            ->selectRaw('SUM(pos_sales.gross_total) AS gross_total')
            ->groupBy('sale_date', 'pos_sales.currency_code')
            ->orderBy('sale_date')
            ->orderBy('pos_sales.currency_code')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $totals[] = new SaleDailyTotals(
                (string) $row->sale_date,
                (int) $row->sale_count,
                (int) $row->net_total,
                (int) $row->vat_total,
                (int) $row->gross_total,
                (string) $row->currency_code,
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
            ->select('pos_sales.currency_code')
            ->selectRaw('MIN(pos_sale_lines.description) AS description')
            ->selectRaw('SUM(pos_sale_lines.quantity) AS quantity')
            ->selectRaw('SUM(pos_sale_lines.net_total) AS net_total')
            ->selectRaw('SUM(pos_sale_lines.gross_total) AS gross_total')
            ->groupBy('pos_sales.currency_code')
            ->groupByRaw($this->usesBinaryCollation() ? 'BINARY pos_sale_lines.description' : 'pos_sale_lines.description');

        foreach ($query->cursor() as $row) {
            yield new SaleProductTotals(
                (string) $row->description,
                (string) $row->quantity,
                (int) $row->net_total,
                (int) $row->gross_total,
                (string) $row->currency_code,
            );
        }
    }

    public function windowTotals(array $windows): array
    {
        if ($windows === []) {
            return [];
        }

        $earliest = $windows[0]->startsAt;
        $latest = $windows[0]->endsAt;
        $bindings = [];
        $columns = [];

        foreach ($windows as $index => $window) {
            $earliest = $window->startsAt < $earliest ? $window->startsAt : $earliest;
            $latest = $window->endsAt > $latest ? $window->endsAt : $latest;
            $condition = 'pos_sales.completed_at >= ? AND pos_sales.completed_at < ?';
            $bounds = [$this->databaseBound($window->startsAt), $this->databaseBound($window->endsAt)];
            $columns[] = "SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END) AS sale_count_{$index}";
            $columns[] = "SUM(CASE WHEN {$condition} THEN pos_sales.gross_total ELSE 0 END) AS gross_total_{$index}";
            array_push($bindings, ...$bounds, ...$bounds);
        }

        /** @var literal-string $columnList */
        $columnList = implode(', ', $columns);

        $rows = Sale::query()
            ->toBase()
            ->where('pos_sales.completed_at', '>=', $this->databaseBound($earliest))
            ->where('pos_sales.completed_at', '<', $this->databaseBound($latest))
            ->select('pos_sales.currency_code')
            ->addSelect(new Expression($columnList))
            ->addBinding($bindings, 'select')
            ->groupBy('pos_sales.currency_code')
            ->orderBy('pos_sales.currency_code')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            foreach (array_keys($windows) as $index) {
                $count = (int) $row->{"sale_count_{$index}"};

                if ($count > 0) {
                    $totals[] = new SaleWindowTotals($index, (string) $row->currency_code, $count, (int) $row->{"gross_total_{$index}"});
                }
            }
        }

        return $totals;
    }

    /**
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    private function inPeriod(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query
            ->where('pos_sales.completed_at', '>=', $this->storedBound($from))
            ->where('pos_sales.completed_at', '<', $this->storedBound($to));
    }

    private function usesBinaryCollation(): bool
    {
        return (new Sale)->getConnection()->getDriverName() !== 'sqlite';
    }

    private function storedBound(CarbonImmutable $bound): CarbonImmutable
    {
        return $bound->setTimezone((string) config('app.timezone'));
    }

    private function databaseBound(CarbonImmutable $bound): string
    {
        return $this->storedBound($bound)->format((new Sale)->getConnection()->getQueryGrammar()->getDateFormat());
    }
}
