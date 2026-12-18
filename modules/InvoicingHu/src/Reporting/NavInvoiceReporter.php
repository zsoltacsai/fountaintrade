<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Reporting;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\ReportsAuthorityOutages;
use FountainTrade\Invoicing\Contracts\Country\SupersedesRejectedReports;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSentReason;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcome;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Models\NavTransaction;
use FountainTrade\InvoicingHu\Models\NavTransactionItem;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavCallResult;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavEndpointRefused;
use FountainTrade\InvoicingHu\Nav\NavInvoiceOperation;
use FountainTrade\InvoicingHu\Nav\NavOutageBreaker;
use FountainTrade\InvoicingHu\Nav\NavProcessingResult;
use FountainTrade\InvoicingHu\Nav\NavRequestSigner;
use FountainTrade\InvoicingHu\Nav\NavSoftwareInvalid;
use FountainTrade\InvoicingHu\Nav\NavValidationMessage;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataBuilder;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataUnbuildable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class NavInvoiceReporter implements ReportsAuthorityOutages, SupersedesRejectedReports, TaxAuthorityReporter
{
    public const int RECOVERY_WAIT_SECONDS = 300;

    private const int LOOKBACK_PADDING_SECONDS = 600;

    private const int MAX_LOOKBACK_DAYS = 7;

    private const int MAX_LIST_PAGES = 5;

    private const int MAX_DETAIL_QUERIES = 20;

    private const array AMBIGUOUS_ERROR_CODES = ['OPERATION_FAILED', 'INVALID_TRANSACTION_ID'];

    private const array AMBIGUOUS_STATUSES = [500, 504];

    public function __construct(
        private TenantContext $tenants,
        private NavReportingEnvironment $environments,
        private NavTechnicalUserSettingsDirectory $directory,
        private NavClient $client,
        private NavOutageBreaker $breaker,
        private InvoiceDataBuilder $builder,
        private NavPayloadStore $payloads,
    ) {}

    public function outagesSince(int $tenantId, CarbonImmutable $since): array
    {
        return $this->breaker->outagesSince($this->environments->for($tenantId), $tenantId, $since);
    }

    public function supersedeRejected(int $tenantId, string $documentNumber): void
    {
        $this->assertTenant($tenantId);

        NavTransaction::query()
            ->where('tenant_id', $tenantId)
            ->where('status', NavTransaction::ABORTED)
            ->whereHas('items', static fn ($items) => $items->where('tenant_id', $tenantId)->where('invoice_number', $documentNumber))
            ->update(['status' => NavTransaction::SUPERSEDED]);
    }

    public function submit(IssuedDocumentData $document): TaxReportReceipt
    {
        $tenantId = $document->document->tenantId;
        $this->assertTenant($tenantId);
        $environment = $this->environments->for($tenantId);
        $credentials = $this->credentials($environment);
        $operation = $this->operationFor($document, $this->xmlFor($document));
        $this->assertAvailable($environment, $tenantId);

        $exchange = $this->guard(fn () => $this->client->tokenExchange($environment, $credentials));
        $this->breaker->record($environment, $tenantId, $exchange->call);

        $token = $exchange->token;

        if ($token === null) {
            throw $this->notSent($exchange->call, 'token_exchange');
        }

        $requestId = NavRequestSigner::requestId();
        $path = $this->payloads->store($tenantId, $requestId, $operation->xml);

        if ($path === null) {
            Log::error('invoicing_hu.nav.payload_store_failed', ['tenant_id' => $tenantId]);

            throw TaxReportNotSent::retryLater('payload_store_failed');
        }

        try {
            $transaction = $this->prepare($environment, $requestId, $path, $operation, $document->documentNumber, $tenantId);
        } catch (TaxReportNotSent|NavOutcomeUncertain $refused) {
            $this->payloads->forget($path);

            throw $refused;
        }

        if ($transaction instanceof TaxReportReceipt) {
            $this->payloads->forget($path);

            return $transaction;
        }

        $result = $this->guard(fn () => $this->client->manageInvoice($environment, $credentials, $token, [$operation], $requestId));
        $this->breaker->record($environment, $tenantId, $result->call);

        if ($result->transactionId !== null) {
            $transaction->forceFill(['transaction_id' => $result->transactionId, 'status' => NavTransaction::SENT, 'sent_at' => now(), 'attempts' => 1, 'last_error_code' => null])->save();

            return new TaxReportReceipt($result->transactionId, CarbonImmutable::now());
        }

        if ($this->ambiguous($result->call)) {
            $transaction->forceFill(['status' => NavTransaction::UNKNOWN, 'sent_at' => now(), 'attempts' => 1, 'last_error_code' => $this->errorCode($result->call)])->save();
            Log::warning('invoicing_hu.nav.request_failed', ['operation' => 'manageInvoice', 'code' => $result->call->errorCode, 'request_id' => $requestId, 'outcome_known' => false]);

            throw new NavOutcomeUncertain($this->errorCode($result->call));
        }

        $transaction->forceFill(['status' => NavTransaction::FAILED, 'attempts' => 1, 'last_error_code' => $this->errorCode($result->call)])->save();

        throw $this->notSent($result->call, 'manage_invoice');
    }

    public function check(TaxReportReceipt $receipt): TaxReportOutcome
    {
        try {
            return $this->resolve($receipt);
        } catch (TaxReportNotSent $notSent) {
            return new TaxReportOutcome(
                $notSent->reason === TaxReportNotSentReason::Halted ? TaxReportOutcomeKind::Halted : TaxReportOutcomeKind::RetryLater,
                $notSent->reasonCode,
            );
        }
    }

    public function recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt
    {
        $tenantId = $document->document->tenantId;
        $this->assertTenant($tenantId);

        $found = NavTransaction::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', [NavTransaction::PREPARED, NavTransaction::UNKNOWN])
            ->whereNull('transaction_id')
            ->whereHas('items', static fn ($items) => $items->where('invoice_number', $document->documentNumber))
            ->orderBy('id')
            ->get();
        $open = array_values($found->all());

        if ($open === []) {
            return null;
        }

        $first = $open[0];
        $latest = $open[count($open) - 1];

        if ($latest->created_at->gt(now()->subSeconds(self::RECOVERY_WAIT_SECONDS))) {
            throw TaxReportNotSent::retryLater('recovery_too_early');
        }

        $environment = NavEnvironment::from($first->environment);
        $credentials = $this->credentials($environment);
        $this->assertAvailable($environment, $tenantId);
        $from = ($first->created_at->lt($sentAt) ? $first->created_at : $sentAt)->subSeconds(self::LOOKBACK_PADDING_SECONDS);
        $floor = CarbonImmutable::now()->subDays(self::MAX_LOOKBACK_DAYS);
        $from = $from->lt($floor) ? $floor : $from;

        $match = $this->findAtAuthority($environment, $credentials, $tenantId, $open, $document->documentNumber, $from);

        if ($match !== null) {
            return $this->adopt($open, $match[0], $match[1]);
        }

        $check = $this->guard(fn () => $this->client->queryInvoiceCheck($environment, $credentials, $document->documentNumber));
        $this->breaker->record($environment, $tenantId, $check->call);

        if (! $check->call->succeeded() || $check->exists === null) {
            throw $this->lookupFailure($check->call, 'invoice_check');
        }

        if ($check->exists) {
            Log::critical('invoicing_hu.nav.recovery_unmatched', ['tenant_id' => $tenantId]);

            throw new NavOutcomeUncertain('invoice_exists_unmatched');
        }

        foreach ($open as $transaction) {
            $transaction->forceFill(['status' => NavTransaction::FAILED, 'last_error_code' => 'not_found_at_authority'])->save();
        }

        return null;
    }

    private function resolve(TaxReportReceipt $receipt): TaxReportOutcome
    {
        $current = $this->tenants->currentTenantId();

        if ($current === null || $current === '') {
            throw TaxReportNotSent::retryLater('tenant_context_missing');
        }

        $tenantId = (int) $current;

        $transaction = NavTransaction::query()
            ->where('tenant_id', $tenantId)
            ->where('transaction_id', $receipt->reference)
            ->first();

        if ($transaction === null) {
            Log::critical('invoicing_hu.nav.transaction_missing', ['tenant_id' => $tenantId]);

            throw TaxReportNotSent::retryLater('transaction_missing');
        }

        $environment = NavEnvironment::from($transaction->environment);
        $credentials = $this->credentials($environment);
        $this->assertAvailable($environment, $tenantId);
        $status = $this->guard(fn () => $this->client->queryTransactionStatus($environment, $credentials, $receipt->reference));
        $this->breaker->record($environment, $tenantId, $status->call);

        if (! $status->call->succeeded()) {
            throw $this->lookupFailure($status->call, 'transaction_status');
        }

        $items = NavTransactionItem::query()->where('tenant_id', $tenantId)->where('nav_transaction_id', $transaction->id)->orderBy('index')->limit(1)->get()->all();
        $item = $items[0] ?? null;
        $result = $this->resultFor($status->results, $item === null ? 1 : $item->index);

        if ($result === null) {
            return new TaxReportOutcome(TaxReportOutcomeKind::RetryLater, 'no_processing_result');
        }

        return $this->outcomeFor($transaction, $item, $result);
    }

    private function outcomeFor(NavTransaction $transaction, ?NavTransactionItem $item, NavProcessingResult $result): TaxReportOutcome
    {
        $errors = $this->codes($result, NavValidationMessage::ERROR);
        $warnings = $this->codes($result, NavValidationMessage::WARN);
        $messages = array_map(static fn (NavValidationMessage $message): array => $message->toArray(), $result->messages);

        if ($result->status === NavProcessingResult::DONE) {
            $kind = $warnings === [] ? 'accepted' : 'accepted_with_warnings';
            $this->persist($transaction, $item, NavTransaction::DONE, $result->status, $kind, $messages);

            return $warnings === []
                ? new TaxReportOutcome(TaxReportOutcomeKind::Accepted)
                : new TaxReportOutcome(TaxReportOutcomeKind::AcceptedWithWarnings, null, $warnings);
        }

        if ($result->status === NavProcessingResult::ABORTED) {
            $this->persist($transaction, $item, NavTransaction::ABORTED, $result->status, 'rejected', $messages);

            return new TaxReportOutcome(TaxReportOutcomeKind::Rejected, $errors[0] ?? 'ABORTED', $errors);
        }

        $this->persist($transaction, $item, $transaction->status, $result->status, null, $messages);

        return new TaxReportOutcome(TaxReportOutcomeKind::RetryLater, $this->safeCode($result->status));
    }

    /**
     * @param  list<array{level: string, code: string|null, tag: string|null, line: int|null}>  $messages
     */
    private function persist(NavTransaction $transaction, ?NavTransactionItem $item, string $status, string $invoiceStatus, ?string $result, array $messages): void
    {
        DB::transaction(function () use ($transaction, $item, $status, $invoiceStatus, $result, $messages): void {
            $transaction->forceFill(['status' => $status])->save();
            $item?->forceFill(['invoice_status' => $invoiceStatus, 'result' => $result, 'messages' => $messages === [] ? null : $messages])->save();
        });
    }

    /**
     * @param  list<NavProcessingResult>  $results
     */
    private function resultFor(array $results, int $index): ?NavProcessingResult
    {
        foreach ($results as $result) {
            if ($result->index === $index) {
                return $result;
            }
        }

        return $results[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function codes(NavProcessingResult $result, string $level): array
    {
        $codes = [];

        foreach ($result->messages as $message) {
            if ($message->level === $level && $message->code !== null && ! in_array($message->code, $codes, true)) {
                $codes[] = $message->code;
            }
        }

        return $codes;
    }

    /**
     * @param  list<NavTransaction>  $open
     * @return array{0: string, 1: NavTransaction}|null
     */
    private function findAtAuthority(NavEnvironment $environment, NavTechnicalUserCredentials $credentials, int $tenantId, array $open, string $documentNumber, CarbonImmutable $from): ?array
    {
        $to = CarbonImmutable::now()->addMinutes(5)->toDateTimeImmutable();
        $listed = [];

        for ($page = 1; $page <= self::MAX_LIST_PAGES; $page++) {
            $list = $this->guard(fn () => $this->client->queryTransactionList($environment, $credentials, $from->toDateTimeImmutable(), $to, $page));
            $this->breaker->record($environment, $tenantId, $list->call);

            if (! $list->call->succeeded()) {
                throw $this->lookupFailure($list->call, 'transaction_list');
            }

            foreach ($list->transactions as $transaction) {
                $listed[] = $transaction->transactionId;
            }

            if ($page >= $list->availablePages) {
                break;
            }
        }

        $listed = array_values(array_unique($listed));
        $known = NavTransaction::query()->where('tenant_id', $tenantId)->where('environment', $environment->value)->whereIn('transaction_id', $listed)->pluck('transaction_id')->all();
        $candidates = array_values(array_diff($listed, $known));

        if (count($candidates) > self::MAX_DETAIL_QUERIES) {
            throw new NavOutcomeUncertain('too_many_candidates');
        }

        foreach ($candidates as $candidate) {
            $status = $this->guard(fn () => $this->client->queryTransactionStatus($environment, $credentials, $candidate, true));
            $this->breaker->record($environment, $tenantId, $status->call);

            if (! $status->call->succeeded()) {
                throw $this->lookupFailure($status->call, 'transaction_status');
            }

            foreach ($status->results as $result) {
                $transaction = $this->matching($open, $result, $documentNumber);

                if ($transaction !== null) {
                    return [$candidate, $transaction];
                }
            }
        }

        return null;
    }

    /**
     * @param  list<NavTransaction>  $open
     */
    private function matching(array $open, NavProcessingResult $result, string $documentNumber): ?NavTransaction
    {
        if ($result->originalRequest === null) {
            return null;
        }

        $decoded = base64_decode($result->originalRequest, true);

        if (! is_string($decoded) || $decoded === '') {
            return null;
        }

        $digest = hash('sha256', $decoded);

        foreach ($open as $transaction) {
            if (hash_equals($transaction->payload_sha256, $digest)) {
                return $transaction;
            }
        }

        if (preg_match('~<(?:[A-Za-z0-9]+:)?invoiceNumber>([^<]{1,50})</~', $decoded, $found) === 1 && $found[1] === $documentNumber) {
            return $open[count($open) - 1];
        }

        return null;
    }

    /**
     * @param  list<NavTransaction>  $open
     */
    private function adopt(array $open, string $transactionId, NavTransaction $matched): TaxReportReceipt
    {
        $sentAt = $matched->sent_at ?? $matched->created_at;

        DB::transaction(function () use ($open, $transactionId, $matched): void {
            foreach ($open as $transaction) {
                if ($transaction->is($matched)) {
                    $transaction->forceFill(['transaction_id' => $transactionId, 'status' => NavTransaction::SENT, 'sent_at' => $matched->sent_at ?? now(), 'last_error_code' => null])->save();

                    continue;
                }

                $transaction->forceFill(['status' => NavTransaction::FAILED, 'last_error_code' => 'superseded'])->save();
            }
        });

        return new TaxReportReceipt($transactionId, CarbonImmutable::instance($sentAt));
    }

    private function prepare(NavEnvironment $environment, string $requestId, string $path, NavInvoiceOperation $operation, string $documentNumber, int $tenantId): NavTransaction|TaxReportReceipt
    {
        return DB::transaction(function () use ($environment, $requestId, $path, $operation, $documentNumber, $tenantId): NavTransaction|TaxReportReceipt {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');

            $existing = NavTransaction::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [NavTransaction::PREPARED, NavTransaction::UNKNOWN, NavTransaction::SENT, NavTransaction::DONE, NavTransaction::ABORTED])
                ->whereHas('items', static fn ($items) => $items->where('tenant_id', $tenantId)->where('invoice_number', $documentNumber))
                ->orderByDesc('id')
                ->first();

            if ($existing !== null) {
                return $this->existing($existing);
            }

            $transaction = NavTransaction::query()->create([
                'environment' => $environment->value,
                'operation' => 'manageInvoice',
                'request_id' => $requestId,
                'status' => NavTransaction::PREPARED,
                'payload_sha256' => hash('sha256', $operation->xml),
                'payload_path' => $path,
                'attempts' => 0,
            ]);

            NavTransactionItem::query()->create([
                'nav_transaction_id' => $transaction->id,
                'index' => 1,
                'invoice_number' => $documentNumber,
                'invoice_operation' => $operation->operation,
            ]);

            return $transaction;
        });
    }

    private function existing(NavTransaction $transaction): TaxReportReceipt
    {
        if ($transaction->status === NavTransaction::ABORTED) {
            throw TaxReportNotSent::rejected('already_rejected_by_authority');
        }

        if ($transaction->transaction_id !== null) {
            return new TaxReportReceipt($transaction->transaction_id, CarbonImmutable::instance($transaction->sent_at ?? $transaction->created_at));
        }

        if ($transaction->created_at->lte(now()->subSeconds(self::RECOVERY_WAIT_SECONDS))) {
            throw new NavOutcomeUncertain('previous_attempt_unresolved');
        }

        throw TaxReportNotSent::retryLater('submission_in_flight');
    }

    private function xmlFor(IssuedDocumentData $document): string
    {
        $correction = $document->correction;
        $original = $document->originalDocumentNumber;

        if ($document->document->type !== InvoiceType::Normal && ($correction === null || $original === null)) {
            throw TaxReportNotSent::retryLater('operation_not_supported');
        }

        try {
            return $correction !== null && $original !== null && $document->document->type !== InvoiceType::Normal
                ? $this->builder->buildCorrection($document->document, $document->documentNumber, $original, $correction)
                : $this->builder->build($document->document, $document->documentNumber);
        } catch (InvoiceDataUnbuildable $unbuildable) {
            Log::error('invoicing_hu.nav.xml_unbuildable', ['tenant_id' => $document->document->tenantId, 'problems' => $unbuildable->problems]);

            throw TaxReportNotSent::rejected('xml_unbuildable', $unbuildable);
        }
    }

    private function operationFor(IssuedDocumentData $document, string $xml): NavInvoiceOperation
    {
        $hash = null;

        if ($document->document->appearance === InvoiceAppearance::Electronic && config('invoicing-hu.nav.electronic_invoice_hash', true) !== false) {
            if ($document->pdfSha3512 === null || preg_match('/^[0-9a-fA-F]{128}$/D', $document->pdfSha3512) !== 1) {
                throw TaxReportNotSent::retryLater('pdf_hash_missing');
            }

            $hash = strtoupper($document->pdfSha3512);
        }

        $kind = match ($document->document->type) {
            InvoiceType::Normal => NavInvoiceOperation::CREATE,
            InvoiceType::Modification => NavInvoiceOperation::MODIFY,
            InvoiceType::Storno => NavInvoiceOperation::STORNO,
        };

        return new NavInvoiceOperation($kind, $xml, $hash);
    }

    private function credentials(NavEnvironment $environment): NavTechnicalUserCredentials
    {
        $credentials = $this->directory->credentials($environment);

        if ($credentials === null || ! $credentials->configured()) {
            throw TaxReportNotSent::halted('CREDENTIALS_MISSING');
        }

        return $credentials;
    }

    private function assertTenant(int $tenantId): void
    {
        if ($this->tenants->currentTenantId() !== (string) $tenantId) {
            Log::critical('invoicing_hu.nav.tenant_context_mismatch');

            throw TaxReportNotSent::retryLater('tenant_context_mismatch');
        }
    }

    private function assertAvailable(NavEnvironment $environment, int $tenantId): void
    {
        if (! $this->breaker->allows($environment, $tenantId)) {
            throw TaxReportNotSent::retryLater('nav_outage');
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $request
     * @return T
     */
    private function guard(callable $request): mixed
    {
        try {
            return $request();
        } catch (NavEndpointRefused|NavSoftwareInvalid $refusal) {
            Log::critical('invoicing_hu.nav.not_configured', ['exception' => $refusal::class]);

            throw TaxReportNotSent::retryLater('nav_not_configured', $refusal);
        }
    }

    private function ambiguous(NavCallResult $call): bool
    {
        if ($call->noResponse) {
            return true;
        }

        return ($call->httpStatus !== null && in_array($call->httpStatus, self::AMBIGUOUS_STATUSES, true)) || in_array($call->errorCode, self::AMBIGUOUS_ERROR_CODES, true);
    }

    private function notSent(NavCallResult $call, string $operation): TaxReportNotSent
    {
        $code = $this->errorCode($call);

        if ($call->outcome === NavCallOutcome::Halted) {
            Log::critical('invoicing_hu.nav.request_failed', ['operation' => $operation, 'code' => $code, 'request_id' => $call->requestId, 'halted' => true]);

            return TaxReportNotSent::halted($code);
        }

        if ($call->outcome === NavCallOutcome::Rejected) {
            Log::critical('invoicing_hu.nav.request_failed', ['operation' => $operation, 'code' => $code, 'request_id' => $call->requestId, 'halted' => false]);
        }

        return TaxReportNotSent::retryLater($code);
    }

    private function lookupFailure(NavCallResult $call, string $operation): TaxReportNotSent|NavOutcomeUncertain
    {
        if ($call->outcome === NavCallOutcome::Rejected) {
            Log::critical('invoicing_hu.nav.request_failed', ['operation' => $operation, 'code' => $this->errorCode($call), 'request_id' => $call->requestId]);

            return new NavOutcomeUncertain($this->errorCode($call));
        }

        return $this->notSent($call, $operation);
    }

    private function errorCode(NavCallResult $call): string
    {
        return $this->safeCode($call->errorCode ?? 'UNKNOWN');
    }

    private function safeCode(string $code): string
    {
        return preg_match('/^[A-Za-z0-9_.:\-]{1,64}$/D', $code) === 1 ? $code : 'UNRECOGNISED';
    }
}
