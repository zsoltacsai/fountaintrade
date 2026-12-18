<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateResolver;
use FountainTrade\Invoicing\Contracts\Country\ForeignCurrencyAvailability;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingStatus;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingStatusDirectory;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveries;
use FountainTrade\Invoicing\Events\InvoiceProviderSelected;
use FountainTrade\Invoicing\Http\Requests\StoreInvoiceRequest;
use FountainTrade\Invoicing\Http\Requests\UpdateInvoiceRequest;
use FountainTrade\Invoicing\Invoices\DraftInvoices;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Invoices\IssueInvoice;
use FountainTrade\Invoicing\Invoices\ReconcileInvoiceProviderOperation;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * @phpstan-type InvoiceInput array{
 *     buyer_name: string,
 *     buyer_tax_number?: string|null,
 *     buyer_country_code: string,
 *     buyer_postal_code?: string|null,
 *     buyer_city?: string|null,
 *     buyer_state?: string|null,
 *     buyer_address_line?: string|null,
 *     buyer_street?: string|null,
 *     buyer_house_number?: string|null,
 *     buyer_email?: string|null,
 *     buyer_eu_vat_number?: string|null,
 *     buyer_taxpayer_status?: string|null,
 *     appearance?: string|null,
 *     cash_accounting?: bool|null,
 *     note?: string|null,
 *     invoice_date?: string|null,
 *     fulfillment_date?: string|null,
 *     due_date?: string|null,
 *     payment_method?: string|null,
 *     language_code?: string|null,
 *     lines: list<array{
 *         description: string,
 *         quantity: string,
 *         unit_price: string,
 *         vat_rate_bp: int,
 *         unit?: string|null,
 *         vat_rate_code?: string|null
 *     }>
 * }
 */
final readonly class InvoiceController
{
    private const array UNCERTAIN_REASON_KEYS = [
        'invalid_provider_response' => 'invoicing::invoicing.uncertain_reasons.invalid_provider_response',
        'provider_document_mismatch' => 'invoicing::invoicing.uncertain_reasons.provider_document_mismatch',
        'duplicate_vendor_id_unresolved' => 'invoicing::invoicing.uncertain_reasons.duplicate_vendor_id_unresolved',
        'document_not_issued' => 'invoicing::invoicing.uncertain_reasons.document_not_issued',
        'document_type_mismatch' => 'invoicing::invoicing.uncertain_reasons.document_type_mismatch',
        'operation_reference_mismatch' => 'invoicing::invoicing.uncertain_reasons.operation_reference_mismatch',
        'invalid_invoice_date' => 'invoicing::invoicing.uncertain_reasons.invalid_invoice_date',
        'invoice_date_mismatch' => 'invoicing::invoicing.uncertain_reasons.invoice_date_mismatch',
        'currency_mismatch' => 'invoicing::invoicing.uncertain_reasons.currency_mismatch',
        'partner_mismatch' => 'invoicing::invoicing.uncertain_reasons.partner_mismatch',
        'provider_totals_mismatch' => 'invoicing::invoicing.uncertain_reasons.provider_totals_mismatch',
        'provider_items_mismatch' => 'invoicing::invoicing.uncertain_reasons.provider_items_mismatch',
        'provider_document_unverifiable' => 'invoicing::invoicing.uncertain_reasons.provider_document_unverifiable',
        'cancellation_state_unknown' => 'invoicing::invoicing.uncertain_reasons.cancellation_state_unknown',
        'cancellation_document_not_found' => 'invoicing::invoicing.uncertain_reasons.cancellation_document_not_found',
        'cancellation_document_ambiguous' => 'invoicing::invoicing.uncertain_reasons.cancellation_document_ambiguous',
        'cancellation_lookup_incomplete' => 'invoicing::invoicing.uncertain_reasons.cancellation_lookup_incomplete',
        'original_already_cancelled' => 'invoicing::invoicing.uncertain_reasons.original_already_cancelled',
    ];

    private const int PAGE_SIZE = 20;

    private const int MAX_PAGE = 1000;

    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private DraftInvoices $invoices,
        private IssueInvoice $issuer,
        private InvoicePdfArchive $pdfArchive,
        private InvoiceProviderRegistry $providers,
        private InvoiceProviderSettingsDirectory $providerSettings,
        private LegacyProviderPolicy $legacyProviders,
        private ReconcileInvoiceProviderOperation $reconciler,
        private FeatureFlags $features,
        private PersonalDataAccessLog $accessLog,
        private AuditLog $audit,
        private InvoiceDeliveries $deliveries,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.view');

        $currency = $this->currencyCode();
        $locale = app()->getLocale();
        $filters = $this->listFilters($request);
        $page = $this->filteredInvoices($filters)->paginate(perPage: self::PAGE_SIZE, page: $filters['page']);
        $invoices = array_map(
            fn (Invoice $invoice): array => $this->serialize($invoice->toData(), $locale),
            $page->items(),
        );
        $invoices = $this->withTaxReporting($invoices);

        if ($invoices !== []) {
            $this->accessLog->record(new PersonalDataAccess(
                kind: PersonalDataAccessKind::Listed,
                subjectType: 'invoicing_invoice',
                subjectId: null,
                count: count($invoices),
                purpose: 'invoice_management',
                fields: ['identity', 'address', 'tax_id'],
                filtered: $filters['search'] !== '' || $filters['status'] !== '',
            ));
        }

        $payload = [
            'currency' => $currency,
            'invoices' => $invoices,
            'pagination' => [
                'page' => $page->currentPage(),
                'per_page' => self::PAGE_SIZE,
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
            'filters' => ['search' => $filters['search'], 'status' => $filters['status']],
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;
        $foreignCurrency = $this->foreignCurrency($tenantId);

        return Inertia::render('invoicing/Index', [
            ...$payload,
            'foreignCurrency' => $foreignCurrency === null ? null : [
                'tax_currency' => $foreignCurrency->taxCurrency,
                'currencies' => $foreignCurrency->currencies,
                'basis' => $foreignCurrency->basis,
            ],
            'exchangeRateSettingsUrl' => $foreignCurrency !== null && Route::has('invoicing.hu.exchange-rate.show') && Gate::allows('invoicing.own.manage')
                ? route('invoicing.hu.exchange-rate.show')
                : null,
            'canManage' => Gate::allows('invoicing.invoices.manage'),
            'canIssue' => Gate::allows('invoicing.invoices.issue'),
            'canSend' => Gate::allows('invoicing.invoices.send'),
            'deliveryEmailEnabled' => $this->deliveries->available(),
            'billingoSettingsUrl' => Route::has('invoicing.billingo.settings') && $this->legacyProviders->selectable('billingo')
                ? route('invoicing.billingo.settings')
                : null,
            'navIncomingSettingsUrl' => $tenant?->summary->countryCode === 'HU' && Route::has('invoicing.nav-incoming.settings')
                ? route('invoicing.nav-incoming.settings')
                : null,
            'receiptDataSettingsUrl' => $tenant?->summary->countryCode === 'HU' && $this->features->active('receipt-data.enyugta') && Route::has('receipt-data.settings')
                ? route('receipt-data.settings')
                : null,
        ]);
    }

    private function foreignCurrency(int $tenantId): ?ForeignCurrencyAvailability
    {
        if ($tenantId <= 0 || ! app()->bound(ExchangeRateResolver::class)) {
            return null;
        }

        return app(ExchangeRateResolver::class)->availability($tenantId);
    }

    /**
     * @return array{page: int, search: string, status: string}
     */
    private function listFilters(Request $request): array
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $page = $request->query('page');

        return [
            'page' => is_string($page) && ctype_digit($page) ? max(1, min((int) $page, self::MAX_PAGE)) : 1,
            'search' => is_string($search) ? mb_substr(trim($search), 0, 80) : '',
            'status' => is_string($status) && InvoiceStatus::tryFrom($status) !== null ? $status : '',
        ];
    }

    /**
     * @param  array{page: int, search: string, status: string}  $filters
     * @return Builder<Invoice>
     */
    private function filteredInvoices(array $filters): Builder
    {
        $query = Invoice::query()->with('lines');

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['search'] !== '') {
            $like = '%'.addcslashes($filters['search'], '\\%_').'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('buyer_name', 'like', $like)
                    ->orWhere('invoice_number', 'like', $like)
                    ->orWhere('buyer_tax_number', 'like', $like);
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function providerSettings(): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        return response()->json([
            'available_providers' => $this->providers->availableCodes(),
            'active_provider' => $this->providerSettings->currentProviderCode(),
            'configured_providers' => array_values(array_filter(
                $this->providerSettings->configuredProviderCodes(),
                $this->legacyProviders->selectable(...),
            )),
        ]);
    }

    public function selectProvider(Request $request): JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        $validated = $request->validate([
            'provider_code' => ['required', 'string', 'regex:/^[a-z][a-z0-9._-]{1,63}$/'],
        ]);
        $provider = $this->providers->find($validated['provider_code']);

        if ($provider === null || ! $this->providers->availableForTenant($provider) || ! $this->legacyProviders->selectable($provider->code())) {
            throw ValidationException::withMessages([
                'provider_code' => __('invoicing::invoicing.errors.provider_unavailable'),
            ]);
        }

        $configurationRules = $provider->configurationRules();
        $storedCredentials = $this->providerSettings->credentialsFor($provider->code());

        if ($request->exists('credentials')) {
            $rules = $configurationRules === []
                ? ['credentials' => ['prohibited']]
                : ['credentials' => ['required', 'array:'.implode(',', array_keys($configurationRules))]];

            foreach ($configurationRules as $key => $fieldRules) {
                $rules['credentials.'.$key] = [...$fieldRules, 'string'];
            }

            /** @var array<string, string> $credentials */
            $credentials = $request->validate($rules)['credentials'] ?? [];
        } else {
            if ($configurationRules !== [] && ! $storedCredentials?->configured()) {
                $rules = [];

                foreach ($configurationRules as $key => $fieldRules) {
                    $rules['credentials.'.$key] = $fieldRules;
                }

                $request->validate($rules);
            }

            $credentials = [];
        }
        $tenantId = $this->tenantContext->currentTenantId();
        abort_if($tenantId === null, 409);

        try {
            $this->providerSettings->select($provider->code(), $credentials);
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                'provider_code' => $this->errorMessage($exception->reason),
            ]);
        }

        event(new InvoiceProviderSelected(
            tenantId: (int) $tenantId,
            providerCode: $provider->code(),
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        return response()->json([
            'active_provider' => $this->providerSettings->currentProviderCode(),
            'configured_providers' => $this->providerSettings->configuredProviderCodes(),
        ]);
    }

    public function store(StoreInvoiceRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        /** @var InvoiceInput $validated */
        $validated = $request->validated();

        try {
            $invoice = $this->invoices->create(
                buyer: $validated,
                lines: $validated['lines'],
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                documentTerms: $this->documentTerms($validated),
            );
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                $this->errorField($exception->reason) => $this->errorMessage($exception->reason, $exception->reference),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invoice' => $this->serialize($invoice, app()->getLocale())], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing::invoicing.drafted', ['id' => $invoice->id])]);

        return redirect()->route('invoicing.index');
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        /** @var InvoiceInput $validated */
        $validated = $request->validated();

        try {
            $data = $this->invoices->update(
                invoice: $invoice,
                buyer: $validated,
                lines: $validated['lines'],
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                documentTerms: $this->documentTerms($validated),
            );
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                $this->errorField($exception->reason) => $this->errorMessage($exception->reason, $exception->reference),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invoice' => $this->serialize($data, app()->getLocale())]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing::invoicing.updated', ['id' => $invoice->id])]);

        return redirect()->route('invoicing.index');
    }

    public function destroy(Request $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.manage');

        $id = $invoice->id;
        try {
            $this->invoices->delete($invoice, $this->actorId($request));
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                'invoice' => $this->errorMessage($exception->reason),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing::invoicing.deleted', ['id' => $id])]);

        return redirect()->route('invoicing.index');
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('invoicing.invoices.view');

        $contents = $this->pdfArchive->contents($invoice);

        abort_if($contents === null, 404);

        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Viewed,
            subjectType: 'invoicing_invoice',
            subjectId: $invoice->id,
            count: 1,
            purpose: 'invoice_management',
            fields: ['identity', 'address', 'tax_id'],
        ));

        $this->audit->record(new AuditEntry(
            action: 'invoicing.invoice.pdf_downloaded',
            tenantId: $invoice->tenant_id,
            actorId: $this->actorId($request),
            subjectType: 'invoicing_invoice',
            subjectId: $invoice->id,
            context: ['invoice_number' => $invoice->invoice_number],
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        ));

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="invoice-%d.pdf"', $invoice->id),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.issue');

        $validated = $request->validate([
            'operation_key' => ['required', 'string', 'min:16', 'max:128', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        try {
            $data = $this->issuer->issue($invoice, $validated['operation_key'], $this->actorId($request));
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                'invoice' => $this->errorMessage($exception->reason, $exception->reference),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invoice' => $this->serialize($data, app()->getLocale())]);
        }

        $message = $data->status->value === 'issued'
            ? __('invoicing::invoicing.issued', ['number' => $data->invoiceNumber])
            : __('invoicing::invoicing.issue_pending');

        Inertia::flash('toast', ['type' => $data->status->value === 'issued' ? 'success' : 'warning', 'message' => $message]);

        return redirect()->route('invoicing.index');
    }

    public function reconcile(Request $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.issue');

        try {
            [$reconciled, $reference] = $this->reconciler->reconcileWithReference($invoice);
            $data = $reconciled->load('lines')->toData();
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                'invoice' => $this->errorMessage($exception->reason),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invoice' => $this->serialize($data, app()->getLocale())]);
        }

        $reverted = $data->status === InvoiceStatus::Draft;

        Inertia::flash('toast', [
            'type' => $reverted ? 'warning' : 'success',
            'message' => $reverted
                ? __('invoicing::invoicing.reconcile_reverted', ['reference' => $reference ?? '-'])
                : __('invoicing::invoicing.reconciled'),
        ]);

        return redirect()->route('invoicing.index');
    }

    public function modification(StoreInvoiceRequest $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.issue');

        /** @var InvoiceInput $validated */
        $validated = $request->validated();

        try {
            $data = $this->invoices->create(
                buyer: $validated,
                lines: $validated['lines'],
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                type: InvoiceType::Modification,
                originalInvoiceId: $invoice->id,
                documentTerms: $this->documentTerms($validated),
            );
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                $this->errorField($exception->reason) => $this->errorMessage($exception->reason, $exception->reference),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invoice' => $this->serialize($data, app()->getLocale())], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing::invoicing.drafted', ['id' => $data->id])]);

        return redirect()->route('invoicing.index');
    }

    public function storno(Request $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.invoices.issue');

        try {
            $data = $this->invoices->createStorno($invoice, $this->actorId($request));
        } catch (InvalidInvoice $exception) {
            throw ValidationException::withMessages([
                'invoice' => $this->errorMessage($exception->reason, $exception->reference),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invoice' => $this->serialize($data, app()->getLocale())], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('invoicing::invoicing.drafted', ['id' => $data->id])]);

        return redirect()->route('invoicing.index');
    }

    /**
     * @param  array<int, array<string, mixed>>  $invoices
     * @return array<int, array<string, mixed>>
     */
    private function withTaxReporting(array $invoices): array
    {
        $statuses = $this->taxReportingStatuses($invoices);

        return array_map(static function (array $invoice) use ($statuses): array {
            $invoiceId = $invoice['id'];
            $status = is_int($invoiceId) ? ($statuses[$invoiceId] ?? null) : null;

            return [...$invoice, 'tax_reporting' => $status === null ? null : [
                'state' => $status->state->value,
                'label' => self::taxReportingLabel($status->state),
                'attempts' => $status->attempts,
                'due_at' => $status->dueAt->toIso8601String(),
                'first_sent_at' => $status->firstSentAt?->toIso8601String(),
                'accepted_at' => $status->acceptedAt?->toIso8601String(),
                'last_outcome_code' => $status->lastOutcomeCode,
                'can_retry' => $status->retryable && Gate::allows('invoicing.invoices.issue'),
            ]];
        }, $invoices);
    }

    /**
     * @param  array<int, array<string, mixed>>  $invoices
     * @return array<int, TaxReportingStatus>
     */
    private function taxReportingStatuses(array $invoices): array
    {
        if ($invoices === [] || ! app()->bound(TaxReportingStatusDirectory::class) || ! Gate::allows('invoicing.tax-reporting.view')) {
            return [];
        }

        $ids = array_values(array_filter(
            array_map(static fn (array $invoice): mixed => $invoice['id'], $invoices),
            is_int(...),
        ));

        return app(TaxReportingStatusDirectory::class)->forInvoices($ids);
    }

    private static function taxReportingLabel(TaxReportingState $state): string
    {
        if ($state === TaxReportingState::Pending) {
            return __('invoicing::invoicing.tax_reporting.states.pending');
        }

        if ($state === TaxReportingState::Submitting) {
            return __('invoicing::invoicing.tax_reporting.states.submitting');
        }

        if ($state === TaxReportingState::AwaitingResult) {
            return __('invoicing::invoicing.tax_reporting.states.awaiting_result');
        }

        if ($state === TaxReportingState::Accepted) {
            return __('invoicing::invoicing.tax_reporting.states.accepted');
        }

        if ($state === TaxReportingState::AcceptedWithWarnings) {
            return __('invoicing::invoicing.tax_reporting.states.accepted_with_warnings');
        }

        if ($state === TaxReportingState::Rejected) {
            return __('invoicing::invoicing.tax_reporting.states.rejected');
        }

        if ($state === TaxReportingState::Unknown) {
            return __('invoicing::invoicing.tax_reporting.states.unknown');
        }

        if ($state === TaxReportingState::RetryLater) {
            return __('invoicing::invoicing.tax_reporting.states.retry_later');
        }

        return __('invoicing::invoicing.tax_reporting.states.halted');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(InvoiceData $invoice, string $locale): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $invoice->currencyCode)->format($locale);

        return [
            'id' => $invoice->id,
            'status' => $invoice->status->value,
            'status_label' => $invoice->status->label(),
            'invoice_number' => $invoice->invoiceNumber,
            'invoice_type' => $invoice->type->value,
            'issued_at' => $invoice->issuedAt?->toIso8601String(),
            'invoice_date' => $invoice->invoiceDate?->format('Y-m-d'),
            'fulfillment_date' => $invoice->fulfillmentDate?->format('Y-m-d'),
            'due_date' => $invoice->dueDate?->format('Y-m-d'),
            'payment_method' => $invoice->paymentMethod,
            'language_code' => $invoice->languageCode,
            'original_invoice_id' => $invoice->originalInvoiceId,
            'provider_code' => $invoice->providerCode,
            'provider_invoice_id' => $invoice->providerInvoiceId,
            'has_pdf' => $invoice->pdfPath !== null,
            'uncertain_reason' => $invoice->status === InvoiceStatus::Uncertain ? $invoice->providerMessageCode : null,
            'uncertain_reason_label' => $invoice->status === InvoiceStatus::Uncertain && $invoice->providerMessageCode !== null ? $this->uncertainReasonLabel($invoice->providerMessageCode) : null,
            'buyer_name' => $invoice->buyerName,
            'buyer_tax_number' => $invoice->buyerTaxNumber,
            'buyer_country_code' => $invoice->buyerCountryCode,
            'buyer_postal_code' => $invoice->buyerPostalCode,
            'buyer_city' => $invoice->buyerCity,
            'buyer_state' => $invoice->buyerState,
            'buyer_address_line' => $invoice->buyerAddressLine,
            'buyer_street' => $invoice->buyerStreet,
            'buyer_house_number' => $invoice->buyerHouseNumber,
            'currency' => $invoice->currencyCode,
            'net_total' => $invoice->netTotal,
            'vat_total' => $invoice->vatTotal,
            'gross_total' => $invoice->grossTotal,
            'net_total_formatted' => $money($invoice->netTotal),
            'vat_total_formatted' => $money($invoice->vatTotal),
            'gross_total_formatted' => $money($invoice->grossTotal),
            'exchange_rate' => $invoice->exchangeRate,
            'exchange_rate_source' => $invoice->exchangeRateSource,
            'exchange_rate_date' => $invoice->exchangeRateDate?->toDateString(),
            'tax_total_tax_currency' => $invoice->taxTotalTaxCurrency,
            'tax_total_tax_currency_formatted' => $invoice->taxTotalTaxCurrency === null ? null : Money::ofMinor($invoice->taxTotalTaxCurrency, $this->taxCurrencyCode())->format($locale),
            'note' => $invoice->note,
            'created_at' => $invoice->createdAt->toIso8601String(),
            'lines' => array_map(static fn (InvoiceLineData $line): array => [
                'id' => $line->id,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price_net' => $line->unitPriceNet,
                'unit_price_net_major' => Money::ofMinor($line->unitPriceNet, $invoice->currencyCode)->majorAmount(),
                'unit_price_net_formatted' => Money::ofMinor($line->unitPriceNet, $invoice->currencyCode)->format($locale),
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'unit' => $line->unit,
                'vat_rate_code' => $line->vatRateCode,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'net_total_formatted' => Money::ofMinor($line->netTotal, $invoice->currencyCode)->format($locale),
                'vat_total_formatted' => Money::ofMinor($line->vatTotal, $invoice->currencyCode)->format($locale),
                'gross_total_formatted' => Money::ofMinor($line->grossTotal, $invoice->currencyCode)->format($locale),
            ], $invoice->lines),
        ];
    }

    private function uncertainReasonLabel(string $code): string
    {
        $key = self::UNCERTAIN_REASON_KEYS[$code] ?? null;

        return $key === null
            ? __('invoicing::invoicing.uncertain_reasons.unknown', ['code' => $code])
            : __($key);
    }

    private function taxCurrencyCode(): string
    {
        return app()->bound(ExchangeRateResolver::class) ? app(ExchangeRateResolver::class)->taxCurrency() : $this->currencyCode();
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }

    /** @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    private function documentTerms(array $validated): array
    {
        return array_intersect_key($validated, array_flip([
            'fulfillment_date',
            'invoice_date',
            'due_date',
            'payment_method',
            'language_code',
            'appearance',
            'cash_accounting',
            'currency_code',
            'exchange_rate',
            'exchange_rate_source',
            'exchange_rate_date',
        ]));
    }

    private function errorField(string $reason): string
    {
        return match ($reason) {
            'empty_lines', 'invalid_line', 'amount_out_of_range' => 'lines',
            default => 'invoice',
        };
    }

    private function exchangeRateCause(?string $cause): string
    {
        return match ($cause) {
            'currency_not_enabled' => __('invoicing::invoicing.errors.exchange_rate_causes.currency_not_enabled'),
            'basis_not_declared' => __('invoicing::invoicing.errors.exchange_rate_causes.basis_not_declared'),
            'rate_not_published' => __('invoicing::invoicing.errors.exchange_rate_causes.rate_not_published'),
            'manual_rate_required' => __('invoicing::invoicing.errors.exchange_rate_causes.manual_rate_required'),
            'manual_rate_invalid' => __('invoicing::invoicing.errors.exchange_rate_causes.manual_rate_invalid'),
            default => __('invoicing::invoicing.errors.exchange_rate_causes.unknown'),
        };
    }

    private function errorMessage(string $reason, ?string $reference = null): string
    {
        return match ($reason) {
            'empty_lines' => __('invoicing::invoicing.errors.empty_lines'),
            'invalid_line' => __('invoicing::invoicing.errors.invalid_line'),
            'amount_out_of_range' => __('invoicing::invoicing.errors.amount_out_of_range', ['line' => number_format((int) DraftInvoices::MAX_LINE_NET_MAJOR, 0, '.', ' '), 'total' => number_format((int) DraftInvoices::MAX_INVOICE_GROSS_MAJOR, 0, '.', ' ')]),
            'invalid_vat_treatment' => __('invoicing::invoicing.errors.invalid_vat_treatment'),
            'already_issued' => __('invoicing::invoicing.errors.already_issued'),
            'operation_key_conflict' => __('invoicing::invoicing.errors.operation_key_conflict'),
            'original_not_issued' => __('invoicing::invoicing.errors.original_not_issued'),
            'original_cancelled' => __('invoicing::invoicing.errors.original_cancelled'),
            'original_modified' => __('invoicing::invoicing.errors.original_modified'),
            'correction_in_progress' => __('invoicing::invoicing.errors.correction_in_progress'),
            'missing_seller_profile' => __('invoicing::invoicing.errors.missing_seller_profile'),
            'provider_unavailable' => __('invoicing::invoicing.errors.provider_unavailable'),
            'issuance_blocked' => __('invoicing::invoicing.errors.issuance_blocked'),
            'foreign_currency_unavailable' => __('invoicing::invoicing.errors.foreign_currency_unavailable'),
            'exchange_rate_unavailable' => __('invoicing::invoicing.errors.exchange_rate_unavailable', ['cause' => $this->exchangeRateCause($reference)]),
            'legacy_provider_retired' => __('invoicing::invoicing.errors.legacy_provider_retired'),
            'not_uncertain' => __('invoicing::invoicing.errors.not_uncertain'),
            'provider_rejected' => __('invoicing::invoicing.errors.provider_rejected', ['reference' => $reference ?? '-']),
            'invalid_pdf' => __('invoicing::invoicing.errors.invalid_pdf'),
            'pdf_already_stored' => __('invoicing::invoicing.errors.pdf_already_stored'),
            default => __('invoicing::invoicing.errors.unknown_tenant'),
        };
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
