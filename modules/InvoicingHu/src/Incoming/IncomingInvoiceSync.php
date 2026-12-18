<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Models\IncomingInvoice;
use FountainTrade\InvoicingHu\Models\IncomingInvoiceLine;
use FountainTrade\InvoicingHu\Models\IncomingSyncRun;
use FountainTrade\InvoicingHu\Models\IncomingVatSummary;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavCallResult;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavEndpoint;
use FountainTrade\InvoicingHu\Nav\NavEndpointRefused;
use FountainTrade\InvoicingHu\Nav\NavInvoiceDigest;
use FountainTrade\InvoicingHu\Nav\NavOutageBreaker;
use FountainTrade\InvoicingHu\Nav\NavSoftware;
use FountainTrade\InvoicingHu\Nav\NavSoftwareInvalid;
use FountainTrade\InvoicingHu\Reporting\NavReportingEnvironment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final readonly class IncomingInvoiceSync
{
    public const string BY_SCHEDULE = 'schedule';

    public const string BY_USER = 'user';

    public const string BY_COMMAND = 'command';

    public function __construct(
        private TenantContext $tenants,
        private NavReportingEnvironment $environments,
        private IncomingInvoiceGate $gate,
        private NavTechnicalUserSettingsDirectory $directory,
        private NavClient $client,
        private NavSoftware $software,
        private NavOutageBreaker $breaker,
        private IncomingInvoiceReader $reader,
        private IncomingPayloadStore $payloads,
        private AuditLog $audit,
    ) {}

    /**
     * @throws IncomingSyncRefused
     */
    public function assertReady(int $tenantId, ?User $actor = null): NavEnvironment
    {
        $this->assertTenant($tenantId);
        $this->gate->assertOpen($tenantId, $actor, $actor === null ? null : IncomingInvoiceGate::SYNC);
        $environment = $this->environments->for($tenantId);

        try {
            NavEndpoint::for($environment);
            $this->software->assertUsable($environment);
        } catch (NavEndpointRefused|NavSoftwareInvalid) {
            throw IncomingSyncRefused::because(IncomingSyncRefused::ENVIRONMENT_UNAVAILABLE);
        }

        $this->credentials($environment);

        return $environment;
    }

    /**
     * @throws IncomingSyncRefused
     */
    public function sync(int $tenantId, string $initiatedBy, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, ?User $actor = null): IncomingSyncResult
    {
        $environment = $this->assertReady($tenantId, $actor);
        $credentials = $this->credentials($environment);
        $today = self::today();
        $end = $to === null || $to->startOfDay()->gt($today) ? $today : $to->startOfDay();
        $start = $from ?? $this->nextStart($environment, $today);
        $windows = IncomingSyncWindows::between($start, $end, $this->setting('window_days', IncomingSyncWindows::MAX_WINDOW_DAYS));

        $lock = Cache::lock('invoicing-hu:incoming-sync:'.$tenantId, 3600);

        if (! $lock->get()) {
            throw IncomingSyncRefused::because(IncomingSyncRefused::SYNC_IN_PROGRESS);
        }

        try {
            $result = $this->run($tenantId, $environment, $credentials, $initiatedBy, $windows);
        } finally {
            $lock->release();
        }

        $this->record($tenantId, $environment, $initiatedBy, $actor, $result);

        return $result;
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now('Europe/Budapest')->toDateString());
    }

    public function nextStart(NavEnvironment $environment, CarbonImmutable $today): CarbonImmutable
    {
        $floor = $today->subDays(IncomingSyncWindows::MAX_RANGE_DAYS);
        $failed = IncomingSyncRun::query()->where('environment', $environment->value)->where('status', IncomingSyncRun::FAILED)->min('window_from');

        if (is_string($failed)) {
            $start = CarbonImmutable::parse($failed);

            return $start->lt($floor) ? $floor : $start;
        }

        $finished = IncomingSyncRun::query()->where('environment', $environment->value)->where('status', IncomingSyncRun::OK)->max('window_to');

        if (is_string($finished)) {
            $start = CarbonImmutable::parse($finished)->subDays($this->setting('overlap_days', 2));

            return $start->gt($today) ? $today : $start;
        }

        return $today->subDays($this->setting('initial_days', 90));
    }

    /**
     * @return array{environment: string, invoices: int, pending_details: int, unreadable: int, next_start: string, last_ok_at: string|null, runs: list<array<string, mixed>>}
     */
    public function status(): array
    {
        $environment = $this->environments->for((string) $this->tenants->currentTenantId());
        $runs = IncomingSyncRun::query()
            ->where('environment', $environment->value)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (IncomingSyncRun $run): array => [
                'run_id' => $run->run_id,
                'initiated_by' => $run->initiated_by,
                'window_from' => $run->window_from->toDateString(),
                'window_to' => $run->window_to->toDateString(),
                'status' => $run->status,
                'pages' => $run->pages,
                'digests' => $run->digests,
                'stored' => $run->stored,
                'updated' => $run->updated,
                'failed_invoices' => $run->failed_invoices,
                'error_code' => $run->error_code,
                'error_message' => $this->errorMessage($run->error_code),
                'next_start' => $run->next_start?->toDateString(),
                'started_at' => $run->started_at->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
            ])
            ->all();
        $runs = array_values($runs);
        $lastOk = IncomingSyncRun::query()->where('environment', $environment->value)->where('status', IncomingSyncRun::OK)->max('finished_at');

        return [
            'environment' => $environment->value,
            'invoices' => IncomingInvoice::query()->where('environment', $environment->value)->count(),
            'pending_details' => IncomingInvoice::query()->where('environment', $environment->value)->whereNull('details_fetched_at')->count(),
            'unreadable' => IncomingInvoice::query()->where('environment', $environment->value)->whereNotNull('unreadable_reason')->count(),
            'next_start' => $this->nextStart($environment, self::today())->toDateString(),
            'last_ok_at' => is_string($lastOk) ? CarbonImmutable::parse($lastOk)->toIso8601String() : null,
            'runs' => $runs,
        ];
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $windows
     */
    private function run(int $tenantId, NavEnvironment $environment, NavTechnicalUserCredentials $credentials, string $initiatedBy, array $windows): IncomingSyncResult
    {
        $runId = (string) Str::ulid();
        $budget = $this->setting('max_details_per_run', 500);
        $failedWindows = 0;
        $stored = 0;
        $updated = 0;
        $failedInvoices = 0;
        $stoppedBecause = null;
        $contiguous = true;
        $coveredUntil = null;
        $count = 0;
        $attempted = [];

        foreach ($windows as [$from, $to]) {
            $count++;
            $run = IncomingSyncRun::query()->create([
                'run_id' => $runId,
                'environment' => $environment->value,
                'initiated_by' => $initiatedBy,
                'window_from' => $from,
                'window_to' => $to,
                'status' => IncomingSyncRun::RUNNING,
                'pages' => 0,
                'digests' => 0,
                'stored' => 0,
                'updated' => 0,
                'failed_invoices' => 0,
                'started_at' => now(),
            ]);

            try {
                $outcome = $this->window($tenantId, $environment, $credentials, $run, $budget, $attempted);
            } catch (Throwable $exception) {
                $run->forceFill([
                    'status' => IncomingSyncRun::FAILED,
                    'error_code' => $exception instanceof IncomingSyncRefused ? $exception->reason : 'INTERNAL_ERROR',
                    'next_start' => $from,
                    'finished_at' => now(),
                ])->save();

                throw $exception;
            }

            $budget = $outcome['budget'];
            $stored += $run->stored;
            $updated += $run->updated;
            $failedInvoices += $run->failed_invoices;
            $failed = $outcome['error'] !== null;
            $run->forceFill([
                'status' => $failed ? IncomingSyncRun::FAILED : IncomingSyncRun::OK,
                'error_code' => $outcome['error'],
                'next_start' => $failed ? $from : $to->subDays(min($this->setting('overlap_days', 2), $from->diffInDays($to))),
                'finished_at' => now(),
            ])->save();

            if ($failed) {
                $failedWindows++;
                $contiguous = false;
            } elseif ($contiguous) {
                $coveredUntil = $to;
            }

            if ($outcome['stop']) {
                $stoppedBecause = $outcome['error'];

                break;
            }
        }

        if ($coveredUntil !== null) {
            IncomingSyncRun::query()
                ->where('environment', $environment->value)
                ->where('status', IncomingSyncRun::FAILED)
                ->where('window_from', '>=', $windows[0][0])
                ->where('window_to', '<=', $coveredUntil)
                ->where('run_id', '!=', $runId)
                ->update(['status' => IncomingSyncRun::SUPERSEDED]);
        }

        return new IncomingSyncResult($runId, $count, $failedWindows, $stored, $updated, $failedInvoices, $stoppedBecause);
    }

    /**
     * @param  list<int>  $attempted
     * @return array{error: string|null, stop: bool, budget: int}
     */
    private function window(int $tenantId, NavEnvironment $environment, NavTechnicalUserCredentials $credentials, IncomingSyncRun $run, int $budget, array &$attempted): array
    {
        $from = $run->window_from->toDateTimeImmutable();
        $to = $run->window_to->toDateTimeImmutable();
        $maxPages = $this->setting('max_pages_per_window', 200);
        $page = 1;
        $available = 1;

        do {
            if (! $this->breaker->allows($environment, $tenantId)) {
                return $this->finish($run, 'NAV_OUTAGE', true, $budget);
            }

            try {
                $digest = $this->client->queryInvoiceDigest($environment, $credentials, $from, $to, $page);
            } catch (NavEndpointRefused|NavSoftwareInvalid $refusal) {
                Log::critical('invoicing_hu.incoming.not_configured', ['exception' => $refusal::class]);

                throw IncomingSyncRefused::because(IncomingSyncRefused::ENVIRONMENT_UNAVAILABLE);
            }

            $this->breaker->record($environment, $tenantId, $digest->call);
            $run->pages++;

            if (! $digest->call->succeeded()) {
                return $this->failed($run, $digest->call, $budget);
            }

            foreach ($digest->digests as $item) {
                $run->digests++;
                $this->absorb($environment, $item, $run);
            }

            $available = $digest->availablePages;
            $page++;
        } while ($page <= $available && $page <= $maxPages);

        if ($available > $maxPages) {
            return $this->finish($run, 'TOO_MANY_PAGES', false, $budget);
        }

        return $this->details($tenantId, $environment, $credentials, $run, $budget, $attempted);
    }

    /**
     * @param  list<int>  $attempted
     * @return array{error: string|null, stop: bool, budget: int}
     */
    private function details(int $tenantId, NavEnvironment $environment, NavTechnicalUserCredentials $credentials, IncomingSyncRun $run, int $budget, array &$attempted): array
    {
        $rows = $budget <= 0 ? [] : IncomingInvoice::query()
            ->where('environment', $environment->value)
            ->whereNull('details_fetched_at')
            ->whereNotIn('id', $attempted)
            ->orderBy('id')
            ->limit($budget)
            ->get()
            ->all();

        foreach ($rows as $row) {
            if (! $this->breaker->allows($environment, $tenantId)) {
                return $this->finish($run, 'NAV_OUTAGE', true, $budget);
            }

            $budget--;
            $attempted[] = $row->id;
            $data = $this->client->queryInvoiceData($environment, $credentials, $row->invoice_number, $row->supplier_tax_number);
            $this->breaker->record($environment, $tenantId, $data->call);

            if (! $data->call->succeeded() || $data->xml === null) {
                $run->failed_invoices++;
                $failure = $this->classify($data->call);

                if ($failure['stop']) {
                    return $this->finish($run, $failure['code'], true, $budget);
                }

                continue;
            }

            if (! $this->keep($tenantId, $environment, $row, $data->xml)) {
                $run->failed_invoices++;
            }
        }

        return $this->finish($run, null, false, $budget);
    }

    private function keep(int $tenantId, NavEnvironment $environment, IncomingInvoice $row, string $xml): bool
    {
        try {
            $parsed = $this->reader->read($xml);

            if ($parsed->invoiceNumber !== $row->invoice_number) {
                throw new IncomingInvoiceUnreadable('number_mismatch');
            }
        } catch (IncomingInvoiceUnreadable $unreadable) {
            $row->forceFill(['unreadable_reason' => $unreadable->reason, 'details_fetched_at' => now()])->save();
            Log::warning('invoicing_hu.incoming.unreadable', ['tenant_id' => $tenantId, 'reason' => $unreadable->reason]);

            return false;
        }

        $path = $this->payloads->store($tenantId, $environment->value, $row->supplier_tax_number, $row->invoice_number, $xml);

        if ($path === null) {
            Log::error('invoicing_hu.incoming.payload_store_failed', ['tenant_id' => $tenantId]);

            return false;
        }

        DB::transaction(function () use ($row, $parsed, $path, $xml): void {
            $row->forceFill([
                'currency_code' => $parsed->currencyCode,
                'supplier_address' => $parsed->supplierAddress ?? $row->supplier_address,
                'delivery_date' => $parsed->deliveryDate ?? $row->delivery_date,
                'payment_date' => $parsed->paymentDate ?? $row->payment_date,
                'payment_method' => $parsed->paymentMethod ?? $row->payment_method,
                'original_invoice_number' => $parsed->originalInvoiceNumber ?? $row->original_invoice_number,
                'modification_index' => $parsed->modificationIndex ?? $row->modification_index,
                'net_minor' => $parsed->netMinor,
                'vat_minor' => $parsed->vatMinor,
                'gross_minor' => $parsed->grossMinor,
                'raw_path' => $path,
                'raw_sha256' => hash('sha256', $xml),
                'unreadable_reason' => null,
                'details_fetched_at' => now(),
            ])->save();

            IncomingInvoiceLine::query()->where('incoming_invoice_id', $row->id)->delete();
            IncomingVatSummary::query()->where('incoming_invoice_id', $row->id)->delete();

            foreach ($parsed->lines as $line) {
                IncomingInvoiceLine::query()->create([
                    'incoming_invoice_id' => $row->id,
                    'line_number' => $line->lineNumber,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit' => $line->unit,
                    'vat_rate_bp' => $line->vatRateBasisPoints,
                    'vat_label' => $line->vatLabel,
                    'net_minor' => $line->netMinor,
                    'vat_minor' => $line->vatMinor,
                    'gross_minor' => $line->grossMinor,
                ]);
            }

            foreach ($parsed->vatSummaries as $position => $summary) {
                IncomingVatSummary::query()->create([
                    'incoming_invoice_id' => $row->id,
                    'position' => $position + 1,
                    'vat_rate_bp' => $summary->vatRateBasisPoints,
                    'vat_label' => $summary->vatLabel,
                    'net_minor' => $summary->netMinor,
                    'vat_minor' => $summary->vatMinor,
                    'gross_minor' => $summary->grossMinor,
                ]);
            }
        });

        return true;
    }

    private function absorb(NavEnvironment $environment, NavInvoiceDigest $digest, IncomingSyncRun $run): void
    {
        $attributes = [
            'supplier_name' => $digest->supplierName,
            'customer_tax_number' => $digest->customerTaxNumber,
            'customer_name' => $digest->customerName,
            'issue_date' => $digest->issueDate,
            'delivery_date' => $digest->deliveryDate,
            'payment_date' => $digest->paymentDate,
            'payment_method' => $digest->paymentMethod,
            'currency_code' => $digest->currencyCode,
            'invoice_category' => strtolower($digest->category),
            'nav_operation' => strtolower($digest->operation),
            'original_invoice_number' => $digest->originalInvoiceNumber,
            'modification_index' => $digest->modificationIndex,
            'net_huf_minor' => $this->forint($digest->netAmountHuf),
            'vat_huf_minor' => $this->forint($digest->vatAmountHuf),
            'nav_transaction_id' => $digest->transactionId,
            'nav_inserted_at' => $digest->insertedAt,
            'fetched_at' => now(),
        ];

        $existing = IncomingInvoice::query()
            ->where('environment', $environment->value)
            ->where('invoice_number', $digest->invoiceNumber)
            ->where('supplier_tax_number', $digest->supplierTaxNumber)
            ->first();

        if ($existing === null) {
            IncomingInvoice::query()->create([
                ...$attributes,
                'environment' => $environment->value,
                'invoice_number' => $digest->invoiceNumber,
                'supplier_tax_number' => $digest->supplierTaxNumber,
            ]);
            $run->stored++;

            return;
        }

        $changed = $existing->nav_transaction_id !== $digest->transactionId
            || $existing->modification_index !== $digest->modificationIndex
            || $existing->nav_operation !== $attributes['nav_operation']
            || $existing->invoice_category !== $attributes['invoice_category']
            || $existing->nav_inserted_at?->format('Y-m-d H:i:s') !== $digest->insertedAt;

        $existing->forceFill($changed ? [...$attributes, 'details_fetched_at' => null, 'unreadable_reason' => null] : ['fetched_at' => now()])->save();

        if ($changed) {
            $run->updated++;
        }
    }

    /**
     * @return array{error: string|null, stop: bool, budget: int}
     */
    private function failed(IncomingSyncRun $run, NavCallResult $call, int $budget): array
    {
        $failure = $this->classify($call);

        return $this->finish($run, $failure['code'], $failure['stop'], $budget);
    }

    /**
     * @return array{error: string|null, stop: bool, budget: int}
     */
    private function finish(IncomingSyncRun $run, ?string $error, bool $stop, int $budget): array
    {
        $run->save();

        return ['error' => $error, 'stop' => $stop, 'budget' => $budget];
    }

    /**
     * @return array{code: string, stop: bool}
     */
    private function classify(NavCallResult $call): array
    {
        $code = preg_match('/^[A-Za-z0-9_.:\-]{1,64}$/D', (string) $call->errorCode) === 1 ? (string) $call->errorCode : 'UNRECOGNISED';

        if ($call->outcome === NavCallOutcome::Halted) {
            Log::critical('invoicing_hu.incoming.credentials_rejected', ['code' => $code]);

            return ['code' => $code, 'stop' => true];
        }

        return ['code' => $code, 'stop' => $call->outcome === NavCallOutcome::RetryLater];
    }

    private function errorMessage(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return (string) match (true) {
            $code === 'INVALID_USER_RELATION' => __('invoicing-hu::incoming.run_errors.missing_right'),
            in_array($code, ['INVALID_SECURITY_USER', 'NOT_REGISTERED_CUSTOMER', 'INVALID_CUSTOMER', 'FORBIDDEN', 'INVALID_REQUEST_SIGNATURE', 'INVALID_PASSWORD_HASH_CRYPTO', 'INVALID_REQUEST_SIGNATURE_HASH_CRYPTO'], true) => __('invoicing-hu::incoming.run_errors.credentials_rejected'),
            in_array($code, ['NAV_OUTAGE', 'THROTTLED', 'UNREACHABLE', 'MAINTENANCE_MODE', 'SERVICE_UNAVAILABLE', 'TOO_MANY_REQUESTS', 'OPERATION_FAILED'], true) => __('invoicing-hu::incoming.run_errors.unavailable'),
            $code === 'TOO_MANY_PAGES' => __('invoicing-hu::incoming.run_errors.too_many_pages'),
            default => __('invoicing-hu::incoming.run_errors.rejected'),
        };
    }

    private function forint(?string $amount): ?int
    {
        if ($amount === null) {
            return null;
        }

        try {
            return Money::ofMajor($amount, 'HUF', RoundingRule::HalfUp)->minorAmount();
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function credentials(NavEnvironment $environment): NavTechnicalUserCredentials
    {
        $credentials = $this->directory->credentials($environment);

        if ($credentials === null || ! $credentials->configured()) {
            throw IncomingSyncRefused::because(IncomingSyncRefused::CREDENTIALS_MISSING);
        }

        return $credentials;
    }

    private function assertTenant(int $tenantId): void
    {
        if ($this->tenants->currentTenantId() !== (string) $tenantId) {
            Log::critical('invoicing_hu.incoming.tenant_context_mismatch');

            throw IncomingSyncRefused::because(IncomingSyncRefused::FEATURE_DISABLED);
        }
    }

    private function setting(string $name, int $default): int
    {
        $value = config('invoicing-hu.incoming.'.$name);

        return is_int($value) && $value > 0 ? $value : $default;
    }

    private function record(int $tenantId, NavEnvironment $environment, string $initiatedBy, ?User $actor, IncomingSyncResult $result): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'invoicing-hu.incoming.synced',
                tenantId: $tenantId,
                actorId: $actor?->id,
                subjectType: 'invoicing_hu_incoming_sync',
                subjectId: $result->runId,
                context: [
                    'environment' => $environment->value,
                    'initiated_by' => $initiatedBy,
                    'windows' => $result->windows,
                    'failed_windows' => $result->failedWindows,
                    'stored' => $result->stored,
                    'updated' => $result->updated,
                    'failed_invoices' => $result->failedInvoices,
                    'stopped_because' => $result->stoppedBecause,
                ],
                occurredAt: CarbonImmutable::now(),
            ));
        } catch (Throwable) {
            Log::error('invoicing_hu.incoming.audit_failed', ['tenant_id' => $tenantId]);
        }
    }
}
