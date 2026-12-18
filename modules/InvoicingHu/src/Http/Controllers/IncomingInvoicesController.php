<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\UnknownCurrency;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\InvoicingHu\Http\Requests\ListIncomingInvoicesRequest;
use FountainTrade\InvoicingHu\Http\Requests\SyncIncomingInvoicesRequest;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceGate;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncRefused;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncWindows;
use FountainTrade\InvoicingHu\Jobs\SyncIncomingInvoices;
use FountainTrade\InvoicingHu\Models\IncomingInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class IncomingInvoicesController
{
    public function __construct(
        private IncomingInvoiceGate $gate,
        private IncomingInvoiceSync $sync,
        private TenantContext $tenants,
    ) {}

    public function index(ListIncomingInvoicesRequest $request): JsonResponse|InertiaResponse
    {
        $actor = $this->authorize($request, IncomingInvoiceGate::VIEW);
        $filters = $request->validated();
        $query = IncomingInvoice::query()->where('tenant_id', $this->tenantId())->orderByDesc('issue_date')->orderByDesc('id');

        if (is_string($filters['q'] ?? null) && $filters['q'] !== '') {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(static fn ($inner) => $inner->where('invoice_number', 'like', $term)->orWhere('supplier_name', 'like', $term));
        }

        if (is_string($filters['supplier_tax_number'] ?? null)) {
            $query->where('supplier_tax_number', $filters['supplier_tax_number']);
        }

        if (is_string($filters['issued_from'] ?? null)) {
            $query->where('issue_date', '>=', $filters['issued_from']);
        }

        if (is_string($filters['issued_to'] ?? null)) {
            $query->where('issue_date', '<=', $filters['issued_to']);
        }

        if (is_string($filters['category'] ?? null)) {
            $query->where('invoice_category', $filters['category']);
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 25));

        $payload = [
            'data' => array_map($this->summary(...), $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('invoicing/hu/incoming/Index', [
            'invoices' => $payload,
            'filters' => [
                'q' => is_string($filters['q'] ?? null) ? $filters['q'] : '',
                'issued_from' => is_string($filters['issued_from'] ?? null) ? $filters['issued_from'] : '',
                'issued_to' => is_string($filters['issued_to'] ?? null) ? $filters['issued_to'] : '',
                'category' => is_string($filters['category'] ?? null) ? $filters['category'] : '',
            ],
            'status' => $this->sync->status(),
            'setup_issue' => $this->setupIssue(),
            'can_sync' => $this->gate->blocker($this->tenantId(), $actor, IncomingInvoiceGate::SYNC) === null,
            'keys_url' => route('invoicing.hu.nav-keys.show', absolute: false),
        ]);
    }

    public function show(Request $request, int $incomingInvoice): JsonResponse|InertiaResponse
    {
        $this->authorize($request, IncomingInvoiceGate::VIEW);
        $tenantId = $this->tenantId();
        $invoice = IncomingInvoice::query()
            ->where('tenant_id', $tenantId)
            ->with([
                'lines' => static fn ($query) => $query->where('tenant_id', $tenantId),
                'vatSummaries' => static fn ($query) => $query->where('tenant_id', $tenantId),
            ])
            ->find($incomingInvoice);
        abort_if($invoice === null, 404);

        $detail = [
            ...$this->summary($invoice),
            'supplier_address' => $invoice->supplier_address,
            'customer_tax_number' => $invoice->customer_tax_number,
            'customer_name' => $invoice->customer_name,
            'delivery_date' => $invoice->delivery_date?->toDateString(),
            'payment_method' => $invoice->payment_method,
            'modification_index' => $invoice->modification_index,
            'nav_operation' => $invoice->nav_operation,
            'nav_transaction_id' => $invoice->nav_transaction_id,
            'nav_inserted_at' => $invoice->nav_inserted_at?->toIso8601String(),
            'fetched_at' => $invoice->fetched_at->toIso8601String(),
            'details_fetched_at' => $invoice->details_fetched_at?->toIso8601String(),
            'unreadable_reason' => $invoice->unreadable_reason,
            'lines' => $invoice->lines->map(static fn ($line): array => [
                'line_number' => $line->line_number,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'vat_rate_bp' => $line->vat_rate_bp,
                'vat_label' => $line->vat_label,
                'net_minor' => $line->net_minor,
                'vat_minor' => $line->vat_minor,
                'gross_minor' => $line->gross_minor,
            ])->values()->all(),
            'vat_summary' => $invoice->vatSummaries->map(static fn ($summary): array => [
                'vat_rate_bp' => $summary->vat_rate_bp,
                'vat_label' => $summary->vat_label,
                'net_minor' => $summary->net_minor,
                'vat_minor' => $summary->vat_minor,
                'gross_minor' => $summary->gross_minor,
            ])->values()->all(),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['data' => $detail]);
        }

        return Inertia::render('invoicing/hu/incoming/Show', [
            'invoice' => $detail,
            'index_url' => route('invoicing.hu.incoming.index', absolute: false),
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $this->authorize($request, IncomingInvoiceGate::VIEW);

        return response()->json($this->sync->status());
    }

    public function sync(SyncIncomingInvoicesRequest $request): JsonResponse
    {
        $actor = $this->authorize($request, IncomingInvoiceGate::SYNC);
        $tenantId = $this->tenantId();
        $from = $request->validated('from');
        $to = $request->validated('to');

        try {
            $environment = $this->sync->assertReady($tenantId, $actor);

            if (is_string($from) || is_string($to)) {
                IncomingSyncWindows::between(
                    is_string($from) ? CarbonImmutable::parse($from) : $this->sync->nextStart($environment, IncomingInvoiceSync::today()),
                    is_string($to) ? CarbonImmutable::parse($to) : IncomingInvoiceSync::today(),
                );
            }
        } catch (IncomingSyncRefused $refused) {
            $this->refuse($refused);
        }

        SyncIncomingInvoices::dispatch($tenantId, IncomingInvoiceSync::BY_USER, is_string($from) ? $from : null, is_string($to) ? $to : null);

        return response()->json(['queued' => true], 202);
    }

    private function setupIssue(): ?string
    {
        try {
            $this->sync->assertReady($this->tenantId());
        } catch (IncomingSyncRefused $refused) {
            return in_array($refused->reason, [IncomingSyncRefused::CREDENTIALS_MISSING, IncomingSyncRefused::ENVIRONMENT_UNAVAILABLE], true) ? $refused->reason : null;
        }

        return null;
    }

    private function fractionDigits(string $currencyCode): int
    {
        try {
            return Currency::of($currencyCode)->fractionDigits;
        } catch (UnknownCurrency) {
            return 2;
        }
    }

    private function authorize(Request $request, string $permission): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        if ($this->gate->blocker($this->tenantId(), $actor, $permission) !== null) {
            abort(403);
        }

        return $actor;
    }

    private function tenantId(): int
    {
        $tenantId = $this->tenants->currentTenantId();
        abort_if($tenantId === null || $tenantId === '', 403);

        return (int) $tenantId;
    }

    private function refuse(IncomingSyncRefused $refused): never
    {
        abort_if(in_array($refused->reason, [IncomingSyncRefused::FEATURE_DISABLED, IncomingSyncRefused::PACKAGE_NOT_ENTITLED, IncomingSyncRefused::NOT_AUTHORIZED], true), 403);

        $message = match ($refused->reason) {
            IncomingSyncRefused::CREDENTIALS_MISSING => __('invoicing-hu::incoming.errors.credentials_missing'),
            IncomingSyncRefused::ENVIRONMENT_UNAVAILABLE => __('invoicing-hu::incoming.errors.environment_unavailable'),
            IncomingSyncRefused::SYNC_IN_PROGRESS => __('invoicing-hu::incoming.errors.sync_in_progress'),
            default => __('invoicing-hu::incoming.errors.range_invalid'),
        };

        throw ValidationException::withMessages(['sync' => $message]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(IncomingInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'supplier_tax_number' => $invoice->supplier_tax_number,
            'supplier_name' => $invoice->supplier_name,
            'issue_date' => $invoice->issue_date->toDateString(),
            'payment_date' => $invoice->payment_date?->toDateString(),
            'currency_code' => $invoice->currency_code,
            'fraction_digits' => $this->fractionDigits($invoice->currency_code),
            'category' => $invoice->invoice_category,
            'original_invoice_number' => $invoice->original_invoice_number,
            'net_huf_minor' => $invoice->net_huf_minor,
            'vat_huf_minor' => $invoice->vat_huf_minor,
            'net_minor' => $invoice->net_minor,
            'vat_minor' => $invoice->vat_minor,
            'gross_minor' => $invoice->gross_minor,
            'has_details' => $invoice->details_fetched_at !== null && $invoice->unreadable_reason === null,
        ];
    }
}
