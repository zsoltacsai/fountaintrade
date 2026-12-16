<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Jobs\SubmitReceiptData;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;

final readonly class ReceiptConflictResolver
{
    public const string NOT_CONFLICT = 'not_conflict';

    public const string INVALID_ID = 'invalid_id';

    public const string ID_MISMATCH = 'id_mismatch';

    public const string SUBMITTED = 'submitted';

    public const string REQUEUED = 'requeued';

    public const string STILL_CONFLICT = 'still_conflict';

    public const string UNAVAILABLE = 'unavailable';

    public function __construct(
        private ReceiptDataCredentials $credentials,
        private NavReceiptClient $client,
        private ReceiptSubmissionAuditor $auditor,
        private ReceiptDataGate $gate,
    ) {}

    /**
     * @throws ReceiptSubmissionBlocked
     */
    public function resolve(CarbonImmutable $date, ?string $acceptedNavId = null): string
    {
        $this->gate->assertSystemCaller();

        $submission = ReceiptSubmission::query()->where('applicable_date', $date->toDateString())->first();

        if ($submission === null || $submission->status !== ReceiptSubmissionStatus::Conflict) {
            return self::NOT_CONFLICT;
        }

        if ($acceptedNavId !== null) {
            return $this->accept($submission, $acceptedNavId);
        }

        return $this->reconcile($submission);
    }

    private function accept(ReceiptSubmission $submission, string $navId): string
    {
        if (preg_match('/\A([0-9]{8})_([0-9]{8})_[0-9]+\z/', $navId, $parts) !== 1 || strlen($navId) > 50) {
            return self::INVALID_ID;
        }

        $credentials = $this->credentials->for($submission->environment);
        $taxpayerId = $credentials === null ? null : NavTaxpayerId::fromCredentials($credentials);

        if ($taxpayerId === null) {
            return self::UNAVAILABLE;
        }

        if ($parts[1] !== $taxpayerId || $parts[2] !== $submission->applicable_date->format('Ymd')) {
            return self::ID_MISMATCH;
        }

        return $this->markSubmitted($submission, $navId, 'conflict_accepted');
    }

    private function reconcile(ReceiptSubmission $submission): string
    {
        $credentials = $this->credentials->for($submission->environment);

        if ($credentials === null || ! $credentials->configured()) {
            return self::UNAVAILABLE;
        }

        $existing = $this->client->findExisting($credentials, ReceiptDataReport::fromPayload($submission->payload), $submission->environment);

        return match ($existing->kind) {
            NavOutcomeKind::Found => $this->markSubmitted($submission, (string) $existing->receiptId, 'conflict_reconciled'),
            NavOutcomeKind::NotFound => $this->requeue($submission),
            NavOutcomeKind::Conflict => self::STILL_CONFLICT,
            default => self::UNAVAILABLE,
        };
    }

    private function markSubmitted(ReceiptSubmission $submission, string $navId, string $event): string
    {
        $previousCode = $submission->error_code;
        $affected = $this->transition($submission, [
            'status' => ReceiptSubmissionStatus::Submitted->value,
            'nav_receipt_id' => $navId,
            'error_code' => null,
            'outcome_uncertain' => false,
            'locked_until' => null,
            'next_attempt_at' => null,
            'submitted_at' => now(),
        ]);

        if (! $affected) {
            return self::NOT_CONFLICT;
        }

        $this->auditor->record($submission->refresh(), $event, ['accepted_nav_id' => $navId, 'previous_error_code' => $previousCode]);

        return self::SUBMITTED;
    }

    private function requeue(ReceiptSubmission $submission): string
    {
        $previousCode = $submission->error_code;
        $previousRequestId = $submission->last_request_id;
        $affected = $this->transition($submission, [
            'status' => ReceiptSubmissionStatus::Queued->value,
            'attempts' => 0,
            'error_code' => null,
            'outcome_uncertain' => false,
            'last_request_id' => null,
            'locked_until' => null,
            'next_attempt_at' => null,
        ]);

        if (! $affected) {
            return self::NOT_CONFLICT;
        }

        $this->auditor->record($submission->refresh(), 'conflict_requeued', ['previous_error_code' => $previousCode, 'previous_request_id' => $previousRequestId]);
        SubmitReceiptData::dispatch($submission->tenant_id, $submission->id);

        return self::REQUEUED;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function transition(ReceiptSubmission $submission, array $values): bool
    {
        return ReceiptSubmission::query()
            ->whereKey($submission->id)
            ->where('status', ReceiptSubmissionStatus::Conflict->value)
            ->update($values + ['updated_at' => now()]) === 1;
    }
}
