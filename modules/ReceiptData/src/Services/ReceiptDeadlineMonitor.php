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
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptDeadlineAlert;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use FountainTrade\ReceiptData\Notifications\ReceiptDeadlineNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ReceiptDeadlineMonitor
{
    public const string LEVEL_DUE_SOON = 'due_soon';

    public const string LEVEL_OVERDUE = 'overdue';

    public function __construct(
        private SaleDirectory $sales,
        private ReturnDirectory $returns,
        private ReceiptDataCredentials $credentials,
        private TenantOwners $owners,
        private NotificationCenter $notifications,
        private AuditLog $audit,
        private LoggerInterface $logger,
        private LocaleResolver $locales,
    ) {}

    /**
     * @return list<array{date: string, deadline: string, level: string}>
     */
    public function check(int $tenantId, CarbonImmutable $now): array
    {
        $today = $now->setTimezone('Europe/Budapest')->startOfDay();
        $deadlineDays = max(1, (int) config('receipt-data.deadline.calendar_days', 3));
        $warnDaysLeft = max(0, (int) config('receipt-data.deadline.warn_when_days_left', 1));
        $lookback = max(1, (int) config('receipt-data.deadline.lookback_days', 14));
        $earliest = $today->subDays($lookback + $deadlineDays);
        $monitoringFrom = $this->credentials->productionSavedOn();

        if ($monitoringFrom !== null && $monitoringFrom->greaterThan($earliest)) {
            $earliest = $monitoringFrom;
        }

        $raised = [];

        for ($day = $today->subDays(1); $day->greaterThanOrEqualTo($earliest); $day = $day->subDays(1)) {
            $deadline = $day->addDays($deadlineDays);
            $daysLeft = (int) round($today->diffInDays($deadline, false));

            if ($daysLeft > $warnDaysLeft) {
                continue;
            }

            $level = $daysLeft < 0 ? self::LEVEL_OVERDUE : self::LEVEL_DUE_SOON;

            if ($this->accepted($day) || ! $this->hasDocuments($day)) {
                continue;
            }

            if (! $this->claimAlert($day, $level, $now)) {
                continue;
            }

            if (! $this->notify($tenantId, $day, $deadline, $level)) {
                $this->releaseAlert($day, $level);

                continue;
            }

            $raised[] = ['date' => $day->toDateString(), 'deadline' => $deadline->toDateString(), 'level' => $level];
        }

        return $raised;
    }

    private function accepted(CarbonImmutable $day): bool
    {
        return ReceiptSubmission::query()
            ->where('applicable_date', $day->toDateString())
            ->where('environment', NavEnvironment::Production->value)
            ->whereIn('status', [ReceiptSubmissionStatus::Submitted->value, ReceiptSubmissionStatus::NeedsCorrection->value])
            ->exists();
    }

    private function hasDocuments(CarbonImmutable $day): bool
    {
        $end = $day->endOfDay();

        return $this->sales->between($day, $end) !== [] || $this->returns->between($day, $end) !== [];
    }

    private function claimAlert(CarbonImmutable $day, string $level, CarbonImmutable $now): bool
    {
        try {
            ReceiptDeadlineAlert::query()->create([
                'applicable_date' => $day->toDateString(),
                'level' => $level,
                'notified_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function releaseAlert(CarbonImmutable $day, string $level): void
    {
        ReceiptDeadlineAlert::query()
            ->where('applicable_date', $day->toDateString())
            ->where('level', $level)
            ->delete();
    }

    private function notify(int $tenantId, CarbonImmutable $day, CarbonImmutable $deadline, string $level): bool
    {
        $this->logger->warning('receipt_data.deadline_at_risk', [
            'tenant_id' => $tenantId,
            'applicable_date' => $day->toDateString(),
            'deadline' => $deadline->toDateString(),
            'level' => $level,
        ]);

        try {
            $this->audit->record(new AuditEntry(
                action: 'receipt_data.deadline.'.$level,
                tenantId: $tenantId,
                subjectType: 'receipt_data_submission_day',
                subjectId: $day->toDateString(),
                context: ['applicable_date' => $day->toDateString(), 'deadline' => $deadline->toDateString()],
                occurredAt: CarbonImmutable::now(),
            ));

            foreach ($this->owners->of($tenantId) as $owner) {
                $this->notifications->send($owner, $this->notification($owner, $tenantId, $day, $deadline, $level), $tenantId);
            }
        } catch (Throwable $exception) {
            $this->logger->error('receipt_data.deadline_notice_failed', ['tenant_id' => $tenantId, 'error' => $exception::class]);

            return false;
        }

        return true;
    }

    private function notification(User $owner, int $tenantId, CarbonImmutable $day, CarbonImmutable $deadline, string $level): ReceiptDeadlineNotification
    {
        $notification = new ReceiptDeadlineNotification($day->toDateString(), $deadline->toDateString(), $level);
        $locale = $owner->preferredLocale();

        if ($locale === null) {
            $locale = $this->locales->forTenant((string) $tenantId);
            $this->logger->info('receipt_data.deadline_notice_locale_fallback', ['tenant_id' => $tenantId, 'recipient_id' => $owner->id, 'locale' => $locale]);
        }

        return $locale === null ? $notification : $notification->locale($locale);
    }
}
