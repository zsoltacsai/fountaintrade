<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;
use FountainTrade\ReceiptData\Services\BuildReceiptDataPreview;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptReferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ReceiptDataSettingsController
{
    public function __construct(
        private NavTechnicalUserSettingsDirectory $credentials,
        private NavReceiptAuthToken $authToken,
        private NavReceiptReferenceData $referenceData,
        private BuildReceiptDataPreview $previewBuilder,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
    ) {}

    public function settings(Request $request): InertiaResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $validated = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $validated['date'] ?? now('Europe/Budapest')->format('Y-m-d'), 'Europe/Budapest');
        try {
            $preview = $this->previewBuilder->forDate($date);
        } catch (ReceiptDataPreviewUnavailable) {
            $preview = null;
        }

        return Inertia::render('receipt-data/Settings', [
            'configured' => $this->credentials->credentials()?->configured() ?? false,
            'sandboxUrl' => config('receipt-data.sandbox_base_url'),
            'navCredentialsUrl' => route('invoicing.nav-incoming.settings'),
            'previewDate' => $date->toDateString(),
            'preview' => $preview === null ? null : [
                'applicableDate' => $preview->applicableDate->toDateString(),
                'currencyCode' => $preview->currencyCode,
                'saleDocumentCount' => $preview->saleDocumentCount,
                'modifyingDocumentCount' => $preview->modifyingDocumentCount,
                'totalGrossMinor' => $preview->totalGrossMinor,
                'vatCategories' => $preview->vatCategories,
                'blockingRequirements' => $preview->blockingRequirements,
            ],
            'referenceData' => $request->session()->get('receipt_reference_data'),
            'issuingSoftwareName' => config('receipt-data.issuing_software_name'),
        ]);
    }

    public function testConnection(): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $credentials = $this->credentials->credentials();
        $connected = $credentials !== null && $this->authToken->verify($credentials);

        Inertia::flash('toast', [
            'type' => $connected ? 'success' : 'error',
            'message' => __($connected ? 'receipt-data::receipt.connection_success' : 'receipt-data::receipt.connection_failed'),
        ]);

        return back();
    }

    public function referenceData(): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $credentials = $this->credentials->credentials();
        $categories = $credentials === null ? null : $this->referenceData->vatCategories($credentials);
        $software = $credentials === null ? null : $this->referenceData->issuingSoftware($credentials);

        if ($categories === null || $software === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('receipt-data::receipt.reference_data_failed'),
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('receipt-data::receipt.reference_data_loaded'),
        ]);

        return back()->with('receipt_reference_data', [
            'vatCategories' => $categories,
            'issuingSoftware' => $software,
        ]);
    }

    public function registerSoftware(): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $this->authorizeHungarianTenant();
        $credentials = $this->credentials->credentials();
        $registered = $credentials !== null && $this->referenceData->registerIssuingSoftware(
            $credentials,
            (string) config('receipt-data.issuing_software_name'),
        );

        Inertia::flash('toast', [
            'type' => $registered ? 'success' : 'error',
            'message' => __($registered ? 'receipt-data::receipt.software_registered' : 'receipt-data::receipt.software_registration_failed'),
        ]);

        return back();
    }

    private function authorizeHungarianTenant(): void
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        abort_unless($tenant?->summary->countryCode === 'HU', 404);
    }
}
