<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final readonly class ReceiptSubmissionRunner
{
    public const string FEATURE = 'receipt-data.enyugta-submission';

    public const int MAX_ATTEMPTS = 6;

    public const int LEASE_SECONDS = 300;

    private const array BACKOFF_SECONDS = [60, 300, 900, 3600, 7200];

    public function __construct(
        private ReceiptDataCredentials $credentials,
        private NavReceiptClient $client,
        private FeatureFlags $features,
        private ReceiptDataGate $gate,
        private ReceiptSubmissionAuditor $auditor,
    ) {}

    public function run(int $submissionId): ?int
    {
        if (! $this->features->active(self::FEATURE) || ! $this->gate->enabled()) {
            return null;
        }

        $submission = ReceiptSubmission::query()->find($submissionId);

        if ($submission !== null && $submission->environment === NavEnvironment::Production && ! NavReceiptEndpoint::productionAllowed()) {
            return null;
        }

        if ($submission === null) {
            return null;
        }

        if (! $this->claim($submission)) {
            $this->exhaustIfStale($submission);

            return null;
        }

        $submission->refresh();

        try {
            return $this->attempt($submission);
        } catch (NavEndpointNotAllowed) {
            $this->finish($submission, ReceiptSubmissionStatus::Failed, 'endpoint_not_allowed');
        } catch (InvalidArgumentException) {
            $this->finish($submission, ReceiptSubmissionStatus::Failed, 'payload_invalid');
        } catch (Throwable) {
            return $this->retryLater($submission, 'internal_error', true);
        }

        return null;
    }

    private function attempt(ReceiptSubmission $submission): ?int
    {
        $credentials = $this->credentials->for($submission->environment);

        if ($credentials === null || ! $credentials->configured()) {
            $this->finish($submission, ReceiptSubmissionStatus::Failed, 'credentials_missing');

            return null;
        }

        $report = ReceiptDataReport::fromPayload($submission->payload);

        if ($submission->outcome_uncertain) {
            $existing = $this->client->findExisting($credentials, $report, $submission->environment);

            switch ($existing->kind) {
                case NavOutcomeKind::Found:
                    $this->markSubmitted($submission, (string) $existing->receiptId);

                    return null;
                case NavOutcomeKind::Conflict:
                    $this->finish($submission, ReceiptSubmissionStatus::Conflict, (string) $existing->code);

                    return null;
                case NavOutcomeKind::NotFound:
                    break;
                default:
                    return $this->retryLater($submission, (string) $existing->code, true);
            }
        }

        $reconciledBefore = $submission->outcome_uncertain;
        $requestId = (string) Str::uuid();

        if (! $this->write($submission, ['last_request_id' => $requestId, 'outcome_uncertain' => true])) {
            return null;
        }

        $outcome = $this->client->create(
            $credentials,
            $report,
            (string) config('receipt-data.issuing_software_name'),
            $requestId,
            $submission->environment,
        );

        return match ($outcome->kind) {
            NavOutcomeKind::Accepted => $this->accepted($submission, (string) $outcome->receiptId),
            NavOutcomeKind::Rejected => $reconciledBefore
                ? $this->retryLater($submission, (string) $outcome->code, true)
                : $this->rejected($submission, (string) $outcome->code),
            NavOutcomeKind::Transient => $this->retryLater($submission, (string) $outcome->code, false),
            default => $this->retryLater($submission, (string) $outcome->code, true),
        };
    }

    private function claim(ReceiptSubmission $submission): bool
    {
        $now = now();

        return ReceiptSubmission::query()
            ->whereKey($submission->id)
            ->where(static function (Builder $query) use ($now): void {
                $query->where(static function (Builder $due) use ($now): void {
                    $due->whereIn('status', [ReceiptSubmissionStatus::Queued->value, ReceiptSubmissionStatus::RetryScheduled->value])
                        ->where(static function (Builder $when) use ($now): void {
                            $when->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
                        });
                })->orWhere(static function (Builder $expired) use ($now): void {
                    $expired->where('status', ReceiptSubmissionStatus::Submitting->value)
                        ->where('locked_until', '<', $now)
                        ->where('attempts', '<', self::MAX_ATTEMPTS);
                });
            })
            ->update([
                'status' => ReceiptSubmissionStatus::Submitting->value,
                'attempts' => DB::raw('attempts + 1'),
                'locked_until' => $now->copy()->addSeconds(self::LEASE_SECONDS),
                'last_attempt_at' => $now,
                'next_attempt_at' => null,
                'updated_at' => $now,
            ]) === 1;
    }

    private function exhaustIfStale(ReceiptSubmission $submission): void
    {
        $affected = ReceiptSubmission::query()
            ->whereKey($submission->id)
            ->where('status', ReceiptSubmissionStatus::Submitting->value)
            ->where('locked_until', '<', now())
            ->where('attempts', '>=', self::MAX_ATTEMPTS)
            ->update([
                'status' => ReceiptSubmissionStatus::Failed->value,
                'error_code' => 'attempts_exhausted',
                'locked_until' => null,
                'next_attempt_at' => null,
                'updated_at' => now(),
            ]);

        if ($affected === 1) {
            $this->auditor->record($submission->refresh(), ReceiptSubmissionStatus::Failed->value);
        }
    }

    private function accepted(ReceiptSubmission $submission, string $receiptId): null
    {
        $this->markSubmitted($submission, $receiptId);

        return null;
    }

    private function rejected(ReceiptSubmission $submission, string $code): null
    {
        $this->finish($submission, ReceiptSubmissionStatus::Rejected, $code, ['outcome_uncertain' => false]);

        return null;
    }

    private function markSubmitted(ReceiptSubmission $submission, string $receiptId): void
    {
        $written = $this->write($submission, [
            'status' => ReceiptSubmissionStatus::Submitted->value,
            'nav_receipt_id' => $receiptId,
            'error_code' => null,
            'outcome_uncertain' => false,
            'locked_until' => null,
            'next_attempt_at' => null,
            'submitted_at' => now(),
        ]);

        if ($written) {
            $this->auditor->record($submission, 'submitted', ['nav_receipt_id' => $receiptId]);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function finish(ReceiptSubmission $submission, ReceiptSubmissionStatus $status, string $code, array $extra = []): void
    {
        $written = $this->write($submission, $extra + [
            'status' => $status->value,
            'error_code' => substr($code, 0, 32),
            'locked_until' => null,
            'next_attempt_at' => null,
        ]);

        if ($written) {
            $this->auditor->record($submission, $status->value);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function write(ReceiptSubmission $submission, array $values): bool
    {
        $affected = ReceiptSubmission::query()
            ->whereKey($submission->id)
            ->where('status', ReceiptSubmissionStatus::Submitting->value)
            ->where('environment', $submission->environment->value)
            ->where('attempts', $submission->attempts)
            ->update($values + ['updated_at' => now()]);

        if ($affected !== 1) {
            Log::warning('The result of a superseded receipt data submission attempt was dropped.', [
                'submission_id' => $submission->id,
                'tenant_id' => $submission->tenant_id,
                'environment' => $submission->environment->value,
                'attempt' => $submission->attempts,
            ]);

            return false;
        }

        $submission->forceFill($values)->syncOriginal();

        return true;
    }

    private function retryLater(ReceiptSubmission $submission, string $code, bool $uncertain): ?int
    {
        if ($submission->attempts >= self::MAX_ATTEMPTS) {
            $this->finish($submission, ReceiptSubmissionStatus::Failed, $code, ['outcome_uncertain' => $uncertain]);

            return null;
        }

        $delay = self::BACKOFF_SECONDS[min($submission->attempts, count(self::BACKOFF_SECONDS)) - 1];
        $written = $this->write($submission, [
            'status' => ReceiptSubmissionStatus::RetryScheduled->value,
            'error_code' => substr($code, 0, 32),
            'outcome_uncertain' => $uncertain,
            'locked_until' => null,
            'next_attempt_at' => now()->addSeconds($delay),
        ]);

        if (! $written) {
            return null;
        }

        $this->auditor->record($submission, 'retry_scheduled', ['delay_seconds' => $delay]);

        return $delay;
    }
}
