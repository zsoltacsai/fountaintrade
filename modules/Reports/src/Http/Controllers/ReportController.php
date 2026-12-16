<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Http\Controllers;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Reports\Http\Requests\ReportPeriodRequest;
use FountainTrade\Reports\Reports\DailySalesRow;
use FountainTrade\Reports\Reports\InvoiceReport;
use FountainTrade\Reports\Reports\ProductSalesRow;
use FountainTrade\Reports\Reports\PurchaseReport;
use FountainTrade\Reports\Reports\PurchaseReportRow;
use FountainTrade\Reports\Reports\ReportPeriod;
use FountainTrade\Reports\Reports\ReportService;
use FountainTrade\Reports\Reports\SalesReport;
use FountainTrade\Reports\Reports\StockReportRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ReportController
{
    public function __construct(
        private ReportService $reports,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private Entitlements $entitlements,
    ) {}

    public function index(ReportPeriodRequest $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('reports.view');

        $period = $request->period();
        $locale = app()->getLocale();
        $currency = $this->currencyCode();

        $payload = [
            'period' => [
                'from' => $period->from->toDateString(),
                'to' => $period->to->toDateString(),
            ],
            'currency' => $currency,
            'sales' => $this->serializeSales($this->reports->sales($period, $currency), $currency, $locale),
            'purchases' => $this->serializePurchases($this->reports->purchases($period, $currency), $currency, $locale),
            'invoices' => $this->serializeInvoices($this->reports->invoices($period, $currency), $currency, $locale),
            'stock' => array_map(
                static fn (StockReportRow $row): array => [
                    'location_id' => $row->locationId,
                    'location_name' => $row->locationName,
                    'sku' => $row->sku,
                    'product_name' => $row->productName,
                    'quantity' => $row->quantity,
                ],
                $this->reports->stock(),
            ),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('reports/Index', [
            ...$payload,
            'canExport' => Gate::allows('reports.export') && $this->entitlements->canUseFeature('reports.csv-export'),
        ]);
    }

    public function export(string $report, ReportPeriodRequest $request): StreamedResponse
    {
        Gate::authorize('reports.export');

        $period = $request->period();
        $currency = $this->currencyCode();

        [$filename, $headers, $rows] = match ($report) {
            'sales' => $this->salesCsv($period, $currency),
            'purchases' => $this->purchasesCsv($period, $currency),
            'stock' => $this->stockCsv(),
            default => throw new NotFoundHttpException,
        };

        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                return;
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_map($this->sanitizeCsvCell(...), $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($output, array_map(
                    fn (string|int $cell): string|int => is_int($cell) ? $cell : $this->sanitizeCsvCell($cell),
                    $row,
                ), ';', '"', '');
            }

            fclose($output);
        }, sprintf('reports-%s-%s-%s.csv', $report, $period->from->toDateString(), $period->to->toDateString()), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{0: string, 1: list<string>, 2: list<list<string|int>>}
     */
    private function salesCsv(ReportPeriod $period, string $currency): array
    {
        $report = $this->reports->sales($period, $currency);
        $rows = [];

        foreach ($report->daily as $day) {
            $rows[] = [
                $day->date,
                $day->count,
                $this->major($day->netTotal, $currency),
                $this->major($day->vatTotal, $currency),
                $this->major($day->grossTotal, $currency),
                $day->returnsCount,
                $this->major($day->returnsNetTotal, $currency),
                $this->major($day->returnsVatTotal, $currency),
                $this->major($day->returnsGrossTotal, $currency),
                $this->major($day->netTotal - $day->returnsNetTotal, $currency),
                $this->major($day->vatTotal - $day->returnsVatTotal, $currency),
                $this->major($day->grossTotal - $day->returnsGrossTotal, $currency),
            ];
        }

        $rows[] = [
            'TOTAL',
            $report->count,
            $this->major($report->netTotal, $currency),
            $this->major($report->vatTotal, $currency),
            $this->major($report->grossTotal, $currency),
            $report->returnsCount,
            $this->major($report->returnsNetTotal, $currency),
            $this->major($report->returnsVatTotal, $currency),
            $this->major($report->returnsGrossTotal, $currency),
            $this->major($report->netTotal - $report->returnsNetTotal, $currency),
            $this->major($report->vatTotal - $report->returnsVatTotal, $currency),
            $this->major($report->grossTotal - $report->returnsGrossTotal, $currency),
        ];

        array_push($rows, ...$this->otherCurrencyRows($report->otherCurrencies));

        return ['sales', ['date', 'sales', 'net', 'vat', 'gross', 'returns', 'returns_net', 'returns_vat', 'returns_gross', 'turnover_net', 'turnover_vat', 'turnover_gross'], $rows];
    }

    /**
     * @return array{0: string, 1: list<string>, 2: list<list<string|int>>}
     */
    private function purchasesCsv(ReportPeriod $period, string $currency): array
    {
        $report = $this->reports->purchases($period, $currency);
        $rows = [];

        foreach ($report->rows as $row) {
            $rows[] = [
                $row->id,
                $row->supplierName ?? '',
                $row->receivedAt->toDateString(),
                $this->major($row->netTotal, $currency),
                $this->major($row->vatTotal, $currency),
                $this->major($row->grossTotal, $currency),
            ];
        }

        array_push($rows, ...$this->otherCurrencyRows($report->otherCurrencies));

        return ['purchases', ['receipt', 'supplier', 'received_at', 'net', 'vat', 'gross'], $rows];
    }

    /**
     * @param  array<string, int>  $otherCurrencies
     * @return list<list<string|int>>
     */
    private function otherCurrencyRows(array $otherCurrencies): array
    {
        $rows = [];

        foreach ($otherCurrencies as $code => $count) {
            $rows[] = ['OTHER_CURRENCY_NOT_INCLUDED', (string) $code, $count];
        }

        return $rows;
    }

    /**
     * @return array{0: string, 1: list<string>, 2: list<list<string|int>>}
     */
    private function stockCsv(): array
    {
        $rows = [];

        foreach ($this->reports->stock() as $row) {
            $rows[] = [
                $row->locationName,
                $row->sku ?? '',
                $row->productName ?? '',
                $row->quantity,
            ];
        }

        return ['stock', ['location', 'sku', 'product', 'quantity'], $rows];
    }

    /**
     * @return array{count: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, returns_count: int, returns_net_total: int, returns_vat_total: int, returns_gross_total: int, returns_gross_total_formatted: string, turnover_net_total: int, turnover_vat_total: int, turnover_gross_total: int, turnover_gross_total_formatted: string, other_currencies: array<string, int>, daily: list<array{date: string, count: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, returns_count: int, returns_gross_total: int, returns_gross_total_formatted: string, turnover_gross_total: int, turnover_gross_total_formatted: string}>, top_products: list<array{description: string, quantity: string, net_total: int, gross_total: int, net_total_formatted: string, gross_total_formatted: string}>}
     */
    private function serializeSales(SalesReport $report, string $currency, string $locale): array
    {
        return [
            'count' => $report->count,
            'net_total' => $report->netTotal,
            'vat_total' => $report->vatTotal,
            'gross_total' => $report->grossTotal,
            'net_total_formatted' => $this->format($report->netTotal, $currency, $locale),
            'vat_total_formatted' => $this->format($report->vatTotal, $currency, $locale),
            'gross_total_formatted' => $this->format($report->grossTotal, $currency, $locale),
            'returns_count' => $report->returnsCount,
            'returns_net_total' => $report->returnsNetTotal,
            'returns_vat_total' => $report->returnsVatTotal,
            'returns_gross_total' => $report->returnsGrossTotal,
            'returns_gross_total_formatted' => $this->format($report->returnsGrossTotal, $currency, $locale),
            'turnover_net_total' => $report->netTotal - $report->returnsNetTotal,
            'turnover_vat_total' => $report->vatTotal - $report->returnsVatTotal,
            'turnover_gross_total' => $report->grossTotal - $report->returnsGrossTotal,
            'turnover_gross_total_formatted' => $this->format($report->grossTotal - $report->returnsGrossTotal, $currency, $locale),
            'other_currencies' => $report->otherCurrencies,
            'daily' => array_map(fn (DailySalesRow $row): array => [
                'date' => $row->date,
                'count' => $row->count,
                'net_total' => $row->netTotal,
                'vat_total' => $row->vatTotal,
                'gross_total' => $row->grossTotal,
                'net_total_formatted' => $this->format($row->netTotal, $currency, $locale),
                'vat_total_formatted' => $this->format($row->vatTotal, $currency, $locale),
                'gross_total_formatted' => $this->format($row->grossTotal, $currency, $locale),
                'returns_count' => $row->returnsCount,
                'returns_gross_total' => $row->returnsGrossTotal,
                'returns_gross_total_formatted' => $this->format($row->returnsGrossTotal, $currency, $locale),
                'turnover_gross_total' => $row->grossTotal - $row->returnsGrossTotal,
                'turnover_gross_total_formatted' => $this->format($row->grossTotal - $row->returnsGrossTotal, $currency, $locale),
            ], $report->daily),
            'top_products' => array_map(fn (ProductSalesRow $row): array => [
                'description' => $row->description,
                'quantity' => $row->quantity,
                'net_total' => $row->netTotal,
                'gross_total' => $row->grossTotal,
                'net_total_formatted' => $this->format($row->netTotal, $currency, $locale),
                'gross_total_formatted' => $this->format($row->grossTotal, $currency, $locale),
            ], $report->topProducts),
        ];
    }

    /**
     * @return array{count: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, other_currencies: array<string, int>, rows: list<array{id: int, supplier_name: string|null, received_at: string, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string}>}
     */
    private function serializePurchases(PurchaseReport $report, string $currency, string $locale): array
    {
        return [
            'count' => $report->count,
            'net_total' => $report->netTotal,
            'vat_total' => $report->vatTotal,
            'gross_total' => $report->grossTotal,
            'net_total_formatted' => $this->format($report->netTotal, $currency, $locale),
            'vat_total_formatted' => $this->format($report->vatTotal, $currency, $locale),
            'gross_total_formatted' => $this->format($report->grossTotal, $currency, $locale),
            'other_currencies' => $report->otherCurrencies,
            'rows' => array_map(fn (PurchaseReportRow $row): array => [
                'id' => $row->id,
                'supplier_name' => $row->supplierName,
                'received_at' => $row->receivedAt->toDateString(),
                'net_total' => $row->netTotal,
                'vat_total' => $row->vatTotal,
                'gross_total' => $row->grossTotal,
                'net_total_formatted' => $this->format($row->netTotal, $currency, $locale),
                'vat_total_formatted' => $this->format($row->vatTotal, $currency, $locale),
                'gross_total_formatted' => $this->format($row->grossTotal, $currency, $locale),
            ], $report->rows),
        ];
    }

    /**
     * @return array{count: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, storno_count: int, storno_net_total: int, storno_vat_total: int, storno_gross_total: int, storno_net_total_formatted: string, storno_vat_total_formatted: string, storno_gross_total_formatted: string, other_currencies: array<string, int>}
     */
    private function serializeInvoices(InvoiceReport $report, string $currency, string $locale): array
    {
        return [
            'count' => $report->count,
            'net_total' => $report->netTotal,
            'vat_total' => $report->vatTotal,
            'gross_total' => $report->grossTotal,
            'net_total_formatted' => $this->format($report->netTotal, $currency, $locale),
            'vat_total_formatted' => $this->format($report->vatTotal, $currency, $locale),
            'gross_total_formatted' => $this->format($report->grossTotal, $currency, $locale),
            'storno_count' => $report->stornoCount,
            'storno_net_total' => $report->stornoNetTotal,
            'storno_vat_total' => $report->stornoVatTotal,
            'storno_gross_total' => $report->stornoGrossTotal,
            'storno_net_total_formatted' => $this->format($report->stornoNetTotal, $currency, $locale),
            'storno_vat_total_formatted' => $this->format($report->stornoVatTotal, $currency, $locale),
            'storno_gross_total_formatted' => $this->format($report->stornoGrossTotal, $currency, $locale),
            'other_currencies' => $report->otherCurrencies,
        ];
    }

    private function format(int $amount, string $currency, string $locale): string
    {
        return Money::ofMinor($amount, $currency)->format($locale);
    }

    private function major(int $amount, string $currency): string
    {
        return Money::ofMinor($amount, $currency)->majorAmount();
    }

    private function sanitizeCsvCell(string $value): string
    {
        if (preg_match('/\A-?[0-9]+(\.[0-9]+)?\z/', $value) === 1) {
            return $value;
        }

        $trimmed = ltrim($value, " \n\f\v\0");

        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }
}
