<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreview;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;
use FountainTrade\ReceiptData\Contracts\ReceiptDataSubmissions;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionData;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\BuildReceiptDataPreview;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptReferenceData;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * @phpstan-import-type VatCategoryRow from ReceiptDataPreview
 */
final readonly class ReceiptDataSettingsController
{
    public function __construct(
        private NavTechnicalUserSettingsDirectory $credentials,
        private NavReceiptAuthToken $authToken,
        private NavReceiptReferenceData $referenceData,
        private BuildReceiptDataPreview $previewBuilder,
        private NavVatCategoryMappings $vatCategoryMappings,
        private VatRateResolver $vatRates,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private FeatureFlags $features,
        private ReceiptDataSubmissions $submissions,
        private ReceiptProductionController $production,
    ) {}

    public function settings(Request $request): InertiaResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $tenantId = $this->authorizeHungarianTenant();
        $validated = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $validated['date'] ?? now('Europe/Budapest')->format('Y-m-d'), 'Europe/Budapest');
        $submissionEnabled = $this->features->active(ReceiptSubmissionRunner::FEATURE);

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
                'totalNetMinor' => $preview->totalNetMinor,
                'totalVatMinor' => $preview->totalVatMinor,
                'totalGrossMinor' => $preview->totalGrossMinor,
                'totalNetFormatted' => $this->money($preview->totalNetMinor, $preview->currencyCode),
                'totalVatFormatted' => $this->money($preview->totalVatMinor, $preview->currencyCode),
                'totalGrossFormatted' => $this->money($preview->totalGrossMinor, $preview->currencyCode),
                'totalRoundingMinor' => $preview->totalRoundingMinor,
                'totalRoundingFormatted' => $this->money($preview->totalRoundingMinor, $preview->currencyCode),
                'totalSettledFormatted' => $this->money($preview->totalSettledMinor, $preview->currencyCode),
                'vatCategories' => array_map(fn (array $category): array => $category + $this->formattedAmounts($category, $preview->currencyCode), $preview->vatCategories),
                'blockingRequirements' => $preview->blockingRequirements,
            ],
            'referenceData' => $this->sessionReferenceData($request, $tenantId),
            'vatRates' => array_map(static fn ($rate): array => [
                'code' => $rate->code,
                'nameHu' => $rate->nameHu,
                'rateBasisPoints' => $rate->rateBasisPoints,
                'treatment' => $rate->treatment->value,
                'validFrom' => $rate->validFrom->toDateString(),
                'validTo' => $rate->validTo?->toDateString(),
            ], $this->vatRates->forCountry('HU', BudapestCalendarDay::of(now()))),
            'vatMappings' => $this->vatCategoryMappings->forTenant($tenantId),
            'issuingSoftwareName' => config('receipt-data.issuing_software_name'),
            'submissionEnabled' => $submissionEnabled,
            'production' => $this->production->stateFor($request->user()),
            'submissions' => $submissionEnabled ? array_map($this->submissionRow(...), $this->submissions->recent()) : [],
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
        $tenantId = $this->authorizeHungarianTenant();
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
            'tenant_id' => $tenantId,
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

    public function saveVatMapping(Request $request): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $tenantId = $this->authorizeHungarianTenant();
        $validated = $request->validate([
            'vat_rate_code' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/'],
            'nav_category_name' => ['required', 'string', 'max:50'],
            'nav_valid_from' => ['required', 'date_format:Y-m-d'],
            'nav_valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:nav_valid_from'],
        ]);
        /** @var array{vat_rate_code: string, nav_category_name: string, nav_valid_from: string, nav_valid_to?: ?string} $validated */
        $credentials = $this->credentials->credentials();
        $categories = $credentials === null ? null : $this->referenceData->vatCategories($credentials);
        $category = $categories === null ? null : collect($categories)->first(static fn (array $candidate): bool => $candidate['name'] === $validated['nav_category_name']
            && $candidate['valid_from'] === $validated['nav_valid_from']
            && $candidate['valid_to'] === ($validated['nav_valid_to'] ?? null));
        $rate = $this->vatRates->find('HU', $validated['vat_rate_code'], BudapestCalendarDay::of(now()));
        $mismatch = $category !== null && $rate !== null && ! $this->vatCategoryMappings->categoryMatchesRate($category['name'], $rate);
        $saved = $category !== null
            && $rate !== null
            && ! $mismatch
            && $this->vatCategoryMappings->save(
                $tenantId,
                $rate,
                $category['name'],
                CarbonImmutable::parse($category['valid_from'], 'Europe/Budapest'),
                $category['valid_to'] === null ? null : CarbonImmutable::parse($category['valid_to'], 'Europe/Budapest'),
            );

        Inertia::flash('toast', [
            'type' => $saved ? 'success' : 'error',
            'message' => __(match (true) {
                $saved => 'receipt-data::receipt.vat_mapping_saved',
                $mismatch => 'receipt-data::receipt.vat_mapping_rate_mismatch',
                default => 'receipt-data::receipt.vat_mapping_failed',
            }),
        ]);

        if ($categories !== null) {
            $previous = $this->sessionReferenceData($request, $tenantId);

            return back()->with('receipt_reference_data', [
                'tenant_id' => $tenantId,
                'vatCategories' => $categories,
                'issuingSoftware' => $previous['issuingSoftware'] ?? [],
            ]);
        }

        return back();
    }

    public function deleteVatMapping(int $mapping): RedirectResponse
    {
        Gate::authorize('invoicing.invoices.manage');
        $tenantId = $this->authorizeHungarianTenant();
        $deleted = $this->vatCategoryMappings->delete($tenantId, $mapping);

        Inertia::flash('toast', [
            'type' => $deleted ? 'success' : 'error',
            'message' => __($deleted ? 'receipt-data::receipt.vat_mapping_deleted' : 'receipt-data::receipt.vat_mapping_delete_failed'),
        ]);

        return back();
    }

    /** @return array{vatCategories: list<array{name: string, valid_from: string, valid_to: ?string}>, issuingSoftware: list<string>}|null */
    private function sessionReferenceData(Request $request, int $tenantId): ?array
    {
        $referenceData = $request->session()->get('receipt_reference_data');

        if (! is_array($referenceData) || ($referenceData['tenant_id'] ?? null) !== $tenantId) {
            return null;
        }

        $categories = $referenceData['vatCategories'] ?? null;
        $software = $referenceData['issuingSoftware'] ?? null;

        if (! is_array($categories) || ! is_array($software)) {
            return null;
        }

        /** @var list<array{name: string, valid_from: string, valid_to: ?string}> $categories */
        /** @var list<string> $software */

        return [
            'vatCategories' => $categories,
            'issuingSoftware' => $software,
        ];
    }

    /**
     * @param  VatCategoryRow  $category
     * @return array<string, string>
     */
    private function formattedAmounts(array $category, string $currencyCode): array
    {
        return [
            'sale_net_formatted' => $this->money($category['sale_net_minor'], $currencyCode),
            'sale_vat_formatted' => $this->money($category['sale_vat_minor'], $currencyCode),
            'sale_gross_formatted' => $this->money($category['sale_gross_minor'], $currencyCode),
            'modifying_net_formatted' => $this->money($category['modifying_net_minor'], $currencyCode),
            'modifying_vat_formatted' => $this->money($category['modifying_vat_minor'], $currencyCode),
            'modifying_gross_formatted' => $this->money($category['modifying_gross_minor'], $currencyCode),
            'total_net_formatted' => $this->money($category['total_net_minor'], $currencyCode),
            'total_vat_formatted' => $this->money($category['total_vat_minor'], $currencyCode),
            'total_gross_formatted' => $this->money($category['total_gross_minor'], $currencyCode),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function submissionRow(ReceiptSubmissionData $submission): array
    {
        return [
            'id' => $submission->id,
            'applicableDate' => $submission->applicableDate->toDateString(),
            'serialNumber' => $submission->serialNumber,
            'status' => $submission->status->value,
            'attempts' => $submission->attempts,
            'saleDocumentCount' => $submission->saleDocumentCount,
            'modifyingDocumentCount' => $submission->modifyingDocumentCount,
            'totalGrossFormatted' => $this->money($submission->totalGrossMinor, $submission->currencyCode),
            'navReceiptId' => $submission->navReceiptId,
            'errorCode' => $submission->errorCode,
            'nextAttemptAt' => $submission->nextAttemptAt?->toIso8601String(),
            'submittedAt' => $submission->submittedAt?->toIso8601String(),
            'canRetry' => $submission->status->canBeRetriedManually(),
        ];
    }

    private function money(int $minorAmount, string $currencyCode): string
    {
        return Money::ofMinor($minorAmount, $currencyCode)->format(app()->getLocale());
    }

    private function authorizeHungarianTenant(): int
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        abort_unless($tenant?->summary->countryCode === 'HU', 404);

        return $tenantId;
    }
}
