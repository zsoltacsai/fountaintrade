<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Invoices\PlatformInvoiceIssuer;
use FountainTrade\Billing\Models\Invoice;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final readonly class InvoiceListController
{
    public function __construct(private PlatformInvoiceIssuer $issuer) {}

    public function index(): Response
    {
        Gate::authorize('billing.subscription.view');

        $invoices = Invoice::query()
            ->where('livemode', true)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return Inertia::render('billing/Invoices', [
            'invoices' => $invoices->map(fn (Invoice $invoice): array => [
                'id' => $invoice->public_id,
                'paid_at' => $invoice->paid_at?->toIso8601String(),
                'period_start' => $invoice->period_start?->toIso8601String(),
                'period_end' => $invoice->period_end?->toIso8601String(),
                'gross' => Money::ofMinor($invoice->gross_minor, $invoice->currency)->jsonSerialize(),
                'can_download' => $invoice->invoicing_invoice_id !== null && in_array($invoice->status, [Invoice::DRAFTED, Invoice::ISSUED], true),
            ])->all(),
        ]);
    }

    public function pdf(string $invoice): HttpResponse
    {
        Gate::authorize('billing.subscription.view');

        $record = Invoice::query()->where('public_id', $invoice)->where('livemode', true)->firstOrFail();
        $pdf = $record->invoicing_invoice_id === null ? null : $this->issuer->pdf($record->invoicing_invoice_id);

        abort_if($pdf === null, 404);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$record->public_id.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
