<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers\Admin;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Invoices\InvoiceExporter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class InvoiceExportController
{
    public function __construct(private InvoiceExporter $exporter) {}

    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'include_test' => ['sometimes', 'boolean'],
        ]);

        $month = CarbonImmutable::createFromFormat('!Y-m', $validated['month']);
        abort_unless($month instanceof CarbonImmutable, 422);

        return response($this->exporter->csv($month, $request->boolean('include_test')), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="billing-invoices-'.$month->format('Y-m').'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
