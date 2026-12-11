<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Models\Invoice;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;

final readonly class InvoiceExporter
{
    private const array HEADER = [
        'invoice_id', 'paid_at', 'tenant_id', 'tenant_name', 'customer_country', 'customer_vat_id', 'currency',
        'net_minor', 'tax_minor', 'gross_minor', 'tax_treatment', 'tax_rate_basis_points', 'period_start',
        'period_end', 'status', 'provider_invoice_id', 'amount_mismatch', 'livemode', 'review_reason',
    ];

    public function __construct(private TenantDirectory $directory) {}

    public function csv(CarbonImmutable $month, bool $includeTest): string
    {
        $start = $month->startOfMonth();
        $query = Invoice::withoutTenantScope()
            ->where('paid_at', '>=', $start)
            ->where('paid_at', '<', $start->addMonth())
            ->orderBy('paid_at')
            ->orderBy('id');

        if (! $includeTest) {
            $query->where('livemode', true);
        }

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fputcsv($handle, self::HEADER, ',', '"', '');
        $names = [];

        foreach ($query->cursor() as $invoice) {
            $names[$invoice->tenant_id] ??= $this->directory->find($invoice->tenant_id)?->summary->name ?? '';

            fputcsv($handle, array_map($this->cell(...), [
                $invoice->public_id,
                $invoice->paid_at?->toIso8601String() ?? '',
                (string) $invoice->tenant_id,
                $names[$invoice->tenant_id],
                $invoice->customer_country,
                $invoice->customer_vat_id ?? '',
                $invoice->currency,
                (string) $invoice->net_minor,
                (string) $invoice->tax_minor,
                (string) $invoice->gross_minor,
                $invoice->tax_treatment,
                (string) $invoice->tax_rate_basis_points,
                $invoice->period_start?->toIso8601String() ?? '',
                $invoice->period_end?->toIso8601String() ?? '',
                $invoice->status,
                $invoice->provider_invoice_id,
                $invoice->amount_mismatch ? '1' : '0',
                $invoice->livemode ? '1' : '0',
                $invoice->review_reason ?? '',
            ]), ',', '"', '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function cell(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
