<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Deadlines;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOutage;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\ReportsAuthorityOutages;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Models\OwnDeadlineAlert;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Notifications\ReportingDeadlineNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ReportDeadlineMonitor
{
    public const array OPEN = [
        TaxReportingState::Pending,
        TaxReportingState::Submitting,
        TaxReportingState::RetryLater,
        TaxReportingState::Unknown,
        TaxReportingState::Halted,
    ];

    public function __construct(
        private InvoiceCountryProfileRegistry $profiles,
        private IssuanceBlock $block,
        private TenantOwners $owners,
        private NotificationCenter $notifications,
        private AuditLog $audit,
        private LocaleResolver $locales,
    ) {}

    /**
     * @return list<array{report_id: int, level: string}>
     */
    public function check(int $tenantId, CarbonImmutable $now, DeadlineThresholds $thresholds): array
    {
        $open = OwnTaxReport::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', self::OPEN)
            ->orderBy('id')
            ->get();

        $outages = $this->outagesFor($tenantId, array_values($open->all()));
        $raised = [];
        $overdue = 0;

        foreach ($open as $report) {
            $start = $this->ownSideStart($report, $outages[$report->country_code] ?? []);

            if ($start === null) {
                continue;
            }

            $hours = (int) floor($start->diffInSeconds($now, false) / 3600);

            if ($hours >= $thresholds->blockHours) {
                $overdue++;
            }

            $level = $this->levelFor($hours, $thresholds);

            if ($level !== null && $this->raise($tenantId, $report, $level, $hours)) {
                $raised[] = ['report_id' => $report->id, 'level' => $level->value];
            }
        }

        $this->block->sync($tenantId, $overdue > 0, $now, $overdue);

        foreach ($this->unresolvedRejections($tenantId, $now, $thresholds) as $report) {
            $days = $this->workingDaysSince($report->updated_at, $now);

            if ($this->raise($tenantId, $report, DeadlineLevel::Manual, $days)) {
                $raised[] = ['report_id' => $report->id, 'level' => DeadlineLevel::Manual->value];
            }
        }

        return $raised;
    }

    /**
     * @param  list<OwnTaxReport>  $reports
     * @return array<string, list<AuthorityOutage>>
     */
    private function outagesFor(int $tenantId, array $reports): array
    {
        $earliest = [];

        foreach ($reports as $report) {
            $current = $earliest[$report->country_code] ?? null;

            if ($current === null || $report->due_at->lessThan($current)) {
                $earliest[$report->country_code] = $report->due_at;
            }
        }

        $outages = [];

        foreach ($earliest as $country => $since) {
            $reporter = $this->profiles->find($country)?->reporter();
            $outages[$country] = $reporter instanceof ReportsAuthorityOutages ? $reporter->outagesSince($tenantId, $since) : [];
        }

        return $outages;
    }

    /**
     * @param  list<AuthorityOutage>  $outages
     */
    private function ownSideStart(OwnTaxReport $report, array $outages): ?CarbonImmutable
    {
        $start = $report->due_at;

        foreach ($outages as $outage) {
            if ($outage->endedAt === null) {
                return null;
            }

            if ($outage->endedAt->greaterThan($start)) {
                $start = $outage->endedAt;
            }
        }

        return $start;
    }

    private function levelFor(int $hours, DeadlineThresholds $thresholds): ?DeadlineLevel
    {
        return match (true) {
            $hours >= $thresholds->urgentHours => DeadlineLevel::Urgent,
            $hours >= $thresholds->blockHours => DeadlineLevel::Blocking,
            $hours >= $thresholds->stuckHours => DeadlineLevel::Stuck,
            default => null,
        };
    }

    /**
     * @return list<OwnTaxReport>
     */
    private function unresolvedRejections(int $tenantId, CarbonImmutable $now, DeadlineThresholds $thresholds): array
    {
        $rejected = OwnTaxReport::query()
            ->where('tenant_id', $tenantId)
            ->where('status', TaxReportingState::Rejected)
            ->where('updated_at', '>=', $now->subDays(60))
            ->orderBy('id')
            ->get()
            ->filter(fn (OwnTaxReport $report): bool => $this->workingDaysSince($report->updated_at, $now) >= $thresholds->rejectedWorkingDays);

        return array_values($rejected->all());
    }

    private function workingDaysSince(CarbonImmutable $from, CarbonImmutable $now): int
    {
        return (int) abs($from->diffInWeekdays($now));
    }

    private function raise(int $tenantId, OwnTaxReport $report, DeadlineLevel $level, int $amount): bool
    {
        $this->claimPreceding($tenantId, $report, $level);

        if (! $this->claim($tenantId, $report, $level)) {
            return false;
        }

        if (! $this->notify($tenantId, $report, $level, $amount)) {
            OwnDeadlineAlert::query()->where('report_id', $report->id)->where('level', $level->value)->delete();

            return false;
        }

        return true;
    }

    private function claimPreceding(int $tenantId, OwnTaxReport $report, DeadlineLevel $level): void
    {
        $lower = match ($level) {
            DeadlineLevel::Urgent => [DeadlineLevel::Stuck, DeadlineLevel::Blocking],
            DeadlineLevel::Blocking => [DeadlineLevel::Stuck],
            default => [],
        };

        foreach ($lower as $preceding) {
            $this->claim($tenantId, $report, $preceding);
        }
    }

    private function claim(int $tenantId, OwnTaxReport $report, DeadlineLevel $level): bool
    {
        try {
            OwnDeadlineAlert::query()->create([
                'tenant_id' => $tenantId,
                'report_id' => $report->id,
                'level' => $level->value,
                'notified_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function notify(int $tenantId, OwnTaxReport $report, DeadlineLevel $level, int $amount): bool
    {
        $number = (string) OwnDocument::query()->where('tenant_id', $tenantId)->whereKey($report->document_id)->value('document_number');

        Log::warning('invoicing-own.deadline.'.$level->value, ['tenant_id' => $tenantId, 'report_id' => $report->id, 'status' => $report->status->value]);

        try {
            $this->audit->record(new AuditEntry(
                action: 'invoicing-own.deadline.'.$level->value,
                tenantId: $tenantId,
                subjectType: 'invoicing_own_document',
                subjectId: $report->document_id,
                context: ['document_number' => $number, 'status' => $report->status->value, 'amount' => $amount],
                occurredAt: now()->toImmutable(),
            ));

            foreach ($this->owners->of($tenantId) as $owner) {
                $this->notifications->send($owner, $this->notification($owner, $tenantId, $level, $number, $amount), $tenantId);
            }
        } catch (Throwable $exception) {
            Log::error('invoicing-own.deadline.notice_failed', ['tenant_id' => $tenantId, 'report_id' => $report->id, 'error' => $exception::class]);

            return false;
        }

        return true;
    }

    private function notification(User $owner, int $tenantId, DeadlineLevel $level, string $number, int $amount): ReportingDeadlineNotification
    {
        $notification = new ReportingDeadlineNotification($level, $number, $amount);
        $locale = $owner->preferredLocale() ?? $this->locales->forTenant((string) $tenantId);

        return $locale === null ? $notification : $notification->locale($locale);
    }
}
