<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;
use FountainTrade\ReceiptData\Contracts\ReceiptDataSubmissions;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final readonly class ReceiptDataSubmissionController
{
    public function __construct(
        private ReceiptDataSubmissions $submissions,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $validated['date'], 'Europe/Budapest');

        if (! $date instanceof CarbonImmutable) {
            abort(422);
        }

        $userId = $this->userId($request);

        return $this->respond(fn () => $this->submissions->submit($date, $userId));
    }

    public function retry(Request $request, int $submission): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $userId = $this->userId($request);

        return $this->respond(function () use ($submission, $userId) {
            $data = $this->submissions->retry($submission, $userId);

            abort_if($data === null, 404);

            return $data;
        });
    }

    private function userId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : null;
    }

    private function respond(callable $action): RedirectResponse
    {
        try {
            $action();
        } catch (ReceiptSubmissionBlocked $blocked) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('receipt-data::receipt.submission_blocked', [
                    'reasons' => implode(', ', array_map(
                        static fn (string $requirement): string => __('receipt-data::receipt.blockers.'.$requirement) === 'receipt-data::receipt.blockers.'.$requirement
                            ? $requirement
                            : __('receipt-data::receipt.blockers.'.$requirement),
                        $blocked->requirements,
                    )),
                ]),
            ]);

            return back();
        } catch (ReceiptDataPreviewUnavailable) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('receipt-data::receipt.preview_unavailable')]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('receipt-data::receipt.submission_queued')]);

        return back();
    }

    private function authorizeHungarianTenant(): void
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        abort_unless($tenant?->summary->countryCode === 'HU', 404);
    }
}
