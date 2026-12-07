<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
    ) {}

    public function run(int $submissionId): ?int
    {
        if (! $this->features->active(self::FEATURE)) {
            return null;
        }

        $submission = ReceiptSubmission::query()->find($submissionId);

        if ($submission !== null && $submission->environment === NavEnvironment::Production && ! NavReceiptEndpoint::productionAllowed()) {
            return null;
        }

        if ($submission === null || ! $this->claim($submission)) {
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

        $requestId = (string) Str::uuid();
        $submission->forceFill(['last_request_id' => $requestId, 'outcome_uncertain' => true])->save();

        $outcome = $this->client->create(
            $credentials,
            $report,
            (string) config('receipt-data.issuing_software_name'),
            $requestId,
            $submission->environment,
        );

        return match ($outcome->kind) {
            NavOutcomeKind::Accepted => $this->accepted($submission, (string) $outcome->receiptId),
            NavOutcomeKind::Rejected => $this->rejected($submission, (string) $outcome->code),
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
                    $expired->where('status', ReceiptSubmissionStatus::Submitting->value)->where('locked_until', '<', $now);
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

    private function accepted(ReceiptSubmission $submission, string $receiptId): null
    {
        $this->markSubmitted($submission, $receiptId);

        return null;
    }

    private function rejected(ReceiptSubmission $submission, string $code): null
    {
        $submission->forceFill(['outcome_uncertain' => false]);
        $this->finish($submission, ReceiptSubmissionStatus::Rejected, $code);

        return null;
    }

    private function markSubmitted(ReceiptSubmission $submission, string $receiptId): void
    {
        $submission->forceFill([
            'status' => ReceiptSubmissionStatus::Submitted,
            'nav_receipt_id' => $receiptId,
            'error_code' => null,
            'outcome_uncertain' => false,
            'locked_until' => null,
            'next_attempt_at' => null,
            'submitted_at' => now(),
        ])->save();
    }

    private function finish(ReceiptSubmission $submission, ReceiptSubmissionStatus $status, string $code): void
    {
        $submission->forceFill([
            'status' => $status,
            'error_code' => substr($code, 0, 32),
            'locked_until' => null,
            'next_attempt_at' => null,
        ])->save();
    }

    private function retryLater(ReceiptSubmission $submission, string $code, bool $uncertain): ?int
    {
        if ($submission->attempts >= self::MAX_ATTEMPTS) {
            $submission->forceFill(['outcome_uncertain' => $uncertain]);
            $this->finish($submission, ReceiptSubmissionStatus::Failed, $code);

            return null;
        }

        $delay = self::BACKOFF_SECONDS[min($submission->attempts, count(self::BACKOFF_SECONDS)) - 1];
        $submission->forceFill([
            'status' => ReceiptSubmissionStatus::RetryScheduled,
            'error_code' => substr($code, 0, 32),
            'outcome_uncertain' => $uncertain,
            'locked_until' => null,
            'next_attempt_at' => now()->addSeconds($delay),
        ])->save();

        return $delay;
    }
}
