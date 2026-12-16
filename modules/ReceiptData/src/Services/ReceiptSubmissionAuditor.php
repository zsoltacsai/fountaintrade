<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use FountainTrade\ReceiptData\Notifications\ReceiptCorrectionNeededNotification;
use FountainTrade\ReceiptData\Notifications\ReceiptSubmissionFailedNotification;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ReceiptSubmissionAuditor
{
    private const int DELIVERY_ATTEMPTS = 2;

    private const array NOTIFIED = [
        ReceiptSubmissionStatus::Rejected,
        ReceiptSubmissionStatus::Failed,
        ReceiptSubmissionStatus::Conflict,
        ReceiptSubmissionStatus::NeedsCorrection,
    ];

    public function __construct(
        private AuditLog $audit,
        private TenantOwners $owners,
        private NotificationCenter $notifications,
        private LocaleResolver $locales,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $extra
     */
    public function record(ReceiptSubmission $submission, string $event, array $extra = []): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'receipt_data.submission.'.$event,
                tenantId: $submission->tenant_id,
                subjectType: 'receipt_data_submission',
                subjectId: $submission->id,
                context: $extra + [
                    'applicable_date' => $submission->applicable_date->format('Y-m-d'),
                    'environment' => $submission->environment->value,
                    'request_id' => $submission->last_request_id,
                    'error_code' => $submission->error_code,
                    'attempts' => $submission->attempts,
                    'requested_by' => $submission->requested_by,
                ],
                occurredAt: CarbonImmutable::now(),
            ));
        } catch (Throwable $exception) {
            $this->logger->error('receipt_data.submission_audit_failed', [
                'tenant_id' => $submission->tenant_id,
                'submission_id' => $submission->id,
                'event' => $event,
                'error' => $exception::class,
            ]);
        }

        if (in_array($submission->status, self::NOTIFIED, true) && $event === $submission->status->value) {
            $this->notify($submission);
        }
    }

    private function notify(ReceiptSubmission $submission): void
    {
        $this->logger->warning('receipt_data.submission_failed', [
            'tenant_id' => $submission->tenant_id,
            'submission_id' => $submission->id,
            'applicable_date' => $submission->applicable_date->format('Y-m-d'),
            'environment' => $submission->environment->value,
            'status' => $submission->status->value,
            'error_code' => $submission->error_code,
        ]);

        try {
            $owners = $this->owners->of($submission->tenant_id);
        } catch (Throwable $exception) {
            $this->logger->error('receipt_data.submission_notice_failed', ['tenant_id' => $submission->tenant_id, 'error' => $exception::class]);

            return;
        }

        foreach ($owners as $owner) {
            $this->notifyOwner($submission, $owner);
        }
    }

    private function notifyOwner(ReceiptSubmission $submission, User $owner): void
    {
        for ($attempt = 1; $attempt <= self::DELIVERY_ATTEMPTS; $attempt++) {
            try {
                $notification = $submission->status === ReceiptSubmissionStatus::NeedsCorrection
                    ? new ReceiptCorrectionNeededNotification($submission->applicable_date->format('Y-m-d'), $submission->environment->value)
                    : new ReceiptSubmissionFailedNotification(
                        $submission->applicable_date->format('Y-m-d'),
                        $submission->status->value,
                        (string) $submission->error_code,
                        $submission->environment->value,
                    );
                $locale = $owner->preferredLocale() ?? $this->locales->forTenant((string) $submission->tenant_id);
                $this->notifications->send($owner, $locale === null ? $notification : $notification->locale($locale), $submission->tenant_id);

                return;
            } catch (Throwable $exception) {
                $this->logger->error('receipt_data.submission_notice_failed', [
                    'tenant_id' => $submission->tenant_id,
                    'submission_id' => $submission->id,
                    'recipient_id' => $owner->id,
                    'attempt' => $attempt,
                    'error' => $exception::class,
                ]);
            }
        }
    }
}
