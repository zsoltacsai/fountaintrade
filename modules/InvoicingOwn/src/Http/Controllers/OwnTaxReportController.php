<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use App\Models\User;
use FountainTrade\InvoicingOwn\Reporting\TaxReportRetries;
use FountainTrade\InvoicingOwn\Reporting\TaxReportRetryRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class OwnTaxReportController
{
    public function __construct(private TaxReportRetries $retries) {}

    public function retry(Request $request, int $invoice): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $report = $this->retries->retryForInvoice($invoice, $actor->id);
        } catch (TaxReportRetryRefused $refused) {
            abort_if($refused->reason === 'not_found', 404);
            abort_if($refused->reason === 'not_authorized', 403);

            throw ValidationException::withMessages(['invoice' => match ($refused->reason) {
                'retry_limit_reached' => __('invoicing-own::own.reporting.errors.retry_limit_reached'),
                'retry_too_soon' => __('invoicing-own::own.reporting.errors.retry_too_soon'),
                default => __('invoicing-own::own.reporting.errors.not_retryable'),
            }]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['status' => $report->status->value, 'resubmissions' => $report->resubmissions], 202);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __('invoicing-own::own.reporting.retried')]);

        return back();
    }
}
