<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptDataSubmissions;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionData;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Jobs\SubmitReceiptData;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class ReceiptSubmissionService implements ReceiptDataSubmissions
{
    private const int CONFLICT_ATTEMPTS = 4;

    private const array CONFLICT_CODES = [1020, 1205, 1213];

    public function __construct(
        private BuildReceiptDataReport $reports,
        private TenantContext $tenantContext,
        private ReceiptDataGate $gate,
        private ReceiptSubmissionAuditor $auditor,
    ) {}

    public function submit(CarbonImmutable $date, ?int $requestedBy = null, bool $allowOpenDay = false): ReceiptSubmissionData
    {
        $this->gate->assertMayRequest($requestedBy);

        return $this->enqueue($this->reports->forDate($date, $allowOpenDay), $requestedBy, false, $allowOpenDay);
    }

    public function submitAsSystem(CarbonImmutable $date, bool $allowOpenDay = false): ReceiptSubmissionData
    {
        $this->gate->assertSystemCaller();

        return $this->enqueue($this->reports->forDate($date, $allowOpenDay), null, false, $allowOpenDay);
    }

    public function retry(int $submissionId, ?int $requestedBy = null): ?ReceiptSubmissionData
    {
        $this->gate->assertMayRequest($requestedBy);

        return $this->requeueRejected($submissionId, $requestedBy);
    }

    public function retryAsSystem(int $submissionId): ?ReceiptSubmissionData
    {
        $this->gate->assertSystemCaller();

        return $this->requeueRejected($submissionId, null);
    }

    private function requeueRejected(int $submissionId, ?int $requestedBy): ?ReceiptSubmissionData
    {
        $submission = ReceiptSubmission::query()->find($submissionId);

        if ($submission === null) {
            return null;
        }

        if (! $submission->status->canBeRetriedManually()) {
            throw ReceiptSubmissionBlocked::because(['not_retryable']);
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $submission->applicable_date->format('Y-m-d'), 'Europe/Budapest');

        if (! $date instanceof CarbonImmutable) {
            throw ReceiptSubmissionBlocked::because(['not_retryable']);
        }

        return $this->enqueue($this->reports->forDate($date, $submission->allow_open_day), $requestedBy, true, $submission->allow_open_day);
    }

    public function find(int $submissionId): ?ReceiptSubmissionData
    {
        if (! $this->gate->enabled()) {
            return null;
        }

        return ReceiptSubmission::query()->find($submissionId)?->toData();
    }

    public function recent(int $limit = 20): array
    {
        if (! $this->gate->enabled()) {
            return [];
        }

        return array_values(ReceiptSubmission::query()
            ->orderByDesc('applicable_date')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (ReceiptSubmission $submission): ReceiptSubmissionData => $submission->toData())
            ->all());
    }

    private function enqueue(ReceiptDataReport $report, ?int $requestedBy, bool $forceRetry, bool $allowOpenDay): ReceiptSubmissionData
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? throw MissingTenantContext::forModel(ReceiptSubmission::class));

        [$submission, $dispatch] = $this->storeWithConflictRetry($report, $requestedBy, $forceRetry, $allowOpenDay);

        if ($dispatch) {
            SubmitReceiptData::dispatch($tenantId, $submission->id)->afterCommit();
        }

        return $submission->refresh()->toData()->withRequeued($dispatch);
    }

    /**
     * @return array{0: ReceiptSubmission, 1: bool}
     */
    private function storeWithConflictRetry(ReceiptDataReport $report, ?int $requestedBy, bool $forceRetry, bool $allowOpenDay): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): array => $this->storeAndAudit($report, $requestedBy, $forceRetry, $allowOpenDay));
            } catch (UniqueConstraintViolationException|DeadlockException|QueryException $exception) {
                if ($attempt >= self::CONFLICT_ATTEMPTS || ! $this->isWriteConflict($exception)) {
                    throw $exception;
                }
            }
        }
    }

    private function isWriteConflict(Throwable $exception): bool
    {
        if ($exception instanceof UniqueConstraintViolationException || $exception instanceof DeadlockException) {
            return true;
        }

        return $exception instanceof QueryException && in_array((int) ($exception->errorInfo[1] ?? 0), self::CONFLICT_CODES, true);
    }

    /**
     * @return array{0: ReceiptSubmission, 1: bool}
     */
    private function storeAndAudit(ReceiptDataReport $report, ?int $requestedBy, bool $forceRetry, bool $allowOpenDay): array
    {
        $previous = ReceiptSubmission::query()->where('applicable_date', $report->applicableDate->toDateString())->lockForUpdate()->first();
        $previousState = $previous === null ? null : [
            'previous_status' => $previous->status->value,
            'previous_environment' => $previous->environment->value,
            'previous_request_id' => $previous->last_request_id,
            'previous_error_code' => $previous->error_code,
            'previous_attempts' => $previous->attempts,
            'previous_nav_receipt_id' => $previous->nav_receipt_id,
        ];

        [$submission, $dispatch] = $this->store($report, $requestedBy, $forceRetry, $allowOpenDay);

        if ($dispatch) {
            $this->auditor->record($submission, 'queued', ['manual_retry' => $forceRetry, 'replaced' => $previousState]);
        }

        return [$submission, $dispatch];
    }

    /**
     * @return array{0: ReceiptSubmission, 1: bool}
     */
    private function store(ReceiptDataReport $report, ?int $requestedBy, bool $forceRetry, bool $allowOpenDay): array
    {
        $existing = ReceiptSubmission::query()
            ->where('applicable_date', $report->applicableDate->toDateString())
            ->lockForUpdate()
            ->first();

        if (NavReceiptEndpoint::environment() !== $report->environment) {
            throw ReceiptSubmissionBlocked::because(['environment_changed']);
        }

        $environment = $report->environment;
        $values = [
            'environment' => $environment,
            'currency_code' => $report->currencyCode,
            'serial_number' => $report->serialNumber,
            'payload' => $report->toPayload(),
            'payload_hash' => $report->hash(),
            'status' => ReceiptSubmissionStatus::Queued,
            'attempts' => 0,
            'next_attempt_at' => null,
            'locked_until' => null,
            'error_code' => null,
            'requested_by' => $requestedBy,
            'allow_open_day' => $allowOpenDay,
        ];

        if ($existing === null) {
            $submission = new ReceiptSubmission($values + ['applicable_date' => $report->applicableDate->toDateString()]);
            $submission->save();

            return [$submission, true];
        }

        if ($existing->environment !== $environment) {
            if ($existing->status === ReceiptSubmissionStatus::Submitting && $existing->locked_until?->isFuture() === true) {
                throw ReceiptSubmissionBlocked::because(['submission_in_progress']);
            }

            if ($existing->outcome_uncertain) {
                throw ReceiptSubmissionBlocked::because(['submission_outcome_unreconciled']);
            }

            if ($existing->environment === NavEnvironment::Production) {
                throw ReceiptSubmissionBlocked::because(['production_submission_exists']);
            }

            return $this->requeue($existing, $values + [
                'outcome_uncertain' => false,
                'last_request_id' => null,
                'last_attempt_at' => null,
                'nav_receipt_id' => null,
                'submitted_at' => null,
            ]);
        }

        $sameData = hash_equals($existing->payload_hash, $report->hash());

        return match ($existing->status) {
            ReceiptSubmissionStatus::Submitted, ReceiptSubmissionStatus::NeedsCorrection => $sameData
                ? [$existing, false]
                : throw ReceiptSubmissionBlocked::because(['already_submitted_with_different_data']),
            ReceiptSubmissionStatus::Conflict => throw ReceiptSubmissionBlocked::because(['conflicting_nav_receipt']),
            ReceiptSubmissionStatus::Submitting => $sameData
                ? [$existing, false]
                : throw ReceiptSubmissionBlocked::because(['submission_in_progress']),
            ReceiptSubmissionStatus::Queued, ReceiptSubmissionStatus::RetryScheduled => $sameData
                ? [$existing, false]
                : $this->requeue($existing, $values),
            ReceiptSubmissionStatus::Rejected, ReceiptSubmissionStatus::Failed => $sameData && ! $forceRetry
                ? [$existing, false]
                : $this->requeue($existing, $values),
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ReceiptSubmission, 1: bool}
     */
    private function requeue(ReceiptSubmission $submission, array $values): array
    {
        $submission->forceFill($values)->save();

        return [$submission, true];
    }
}
