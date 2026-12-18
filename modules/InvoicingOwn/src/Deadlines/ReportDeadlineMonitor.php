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
    private const int MAX_CHAIN_DEPTH = 50;

    public const array OPEN = [
        TaxReportingState::Pending,
        TaxReportingState::Submitting,
        TaxReportingState::AwaitingResult,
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
        $byId = [];

        foreach ($open as $report) {
            $byId[$report->id] = $report;
        }

        foreach ($open as $report) {
            $rejectedAncestor = $this->rejectedAncestor($report, $byId);

            if ($rejectedAncestor !== null) {
                $days = $this->workingDaysSince($rejectedAncestor->updated_at, $now);

                if ($days >= $thresholds->rejectedWorkingDays && $this->raise($tenantId, $report, DeadlineLevel::Waiting, $rejectedAncestor->updated_at, $days)) {
                    $raised[] = ['report_id' => $report->id, 'level' => DeadlineLevel::Waiting->value];
                }

                continue;
            }

            $start = $this->ownSideStart($report, $outages[$report->country_code] ?? []);

            if ($start === null) {
                continue;
            }

            $hours = (int) floor($start->diffInSeconds($now, false) / 3600);

            if ($hours >= $thresholds->blockHours) {
                $overdue++;
            }

            $level = $this->levelFor($hours, $thresholds);

            if ($level !== null && $this->raise($tenantId, $report, $level, $start, $hours)) {
                $raised[] = ['report_id' => $report->id, 'level' => $level->value];
            }
        }

        $this->block->sync($tenantId, $overdue > 0, $now, $overdue);

        foreach ($this->unresolvedRejections($tenantId, $now, $thresholds) as $report) {
            $days = $this->workingDaysSince($report->updated_at, $now);

            if ($this->raise($tenantId, $report, DeadlineLevel::Manual, $report->updated_at, $days)) {
                $raised[] = ['report_id' => $report->id, 'level' => DeadlineLevel::Manual->value];
            }
        }

        return $raised;
    }

    /**
     * @param  array<int, OwnTaxReport>  $open
     */
    private function rejectedAncestor(OwnTaxReport $report, array $open): ?OwnTaxReport
    {
        $current = $report;

        for ($depth = 0; $depth < self::MAX_CHAIN_DEPTH; $depth++) {
            if ($current->depends_on_report_id === null) {
                return null;
            }

            $parent = $open[$current->depends_on_report_id]
                ?? OwnTaxReport::query()->where('tenant_id', $report->tenant_id)->whereKey($current->depends_on_report_id)->first();

            if ($parent === null) {
                return null;
            }

            if ($parent->status === TaxReportingState::Rejected) {
                return $parent;
            }

            if (! in_array($parent->status, self::OPEN, true)) {
                return null;
            }

            $current = $parent;
        }

        return null;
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
            $reported = $reporter instanceof ReportsAuthorityOutages ? $reporter->outagesSince($tenantId, $since) : [];
            $outages[$country] = array_values(array_filter(
                $reported,
                static fn (AuthorityOutage $outage): bool => $outage->tenantId === null || $outage->tenantId === $tenantId,
            ));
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
        }

        foreach ($outages as $outage) {
            if ($outage->endedAt !== null && $outage->endedAt->greaterThan($start)) {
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

    private function raise(int $tenantId, OwnTaxReport $report, DeadlineLevel $level, CarbonImmutable $startedAt, int $amount): bool
    {
        foreach ($this->precedingLevels($level) as $preceding) {
            $this->alertFor($tenantId, $report, $preceding, $startedAt, true);
        }

        $alert = $this->alertFor($tenantId, $report, $level, $startedAt, false);

        if ($alert->completed_at !== null) {
            return false;
        }

        $number = (string) OwnDocument::query()->where('tenant_id', $tenantId)->whereKey($report->document_id)->value('document_number');

        Log::warning('invoicing-own.deadline.'.$level->value, ['tenant_id' => $tenantId, 'report_id' => $report->id, 'status' => $report->status->value]);

        if (! $this->deliver($tenantId, $alert, $level, $number, $amount)) {
            return false;
        }

        try {
            $this->audit->record(new AuditEntry(
                action: 'invoicing-own.deadline.'.$level->value,
                tenantId: $tenantId,
                subjectType: 'invoicing_own_document',
                subjectId: $report->document_id,
                context: ['document_number' => $number, 'status' => $report->status->value, 'amount' => $amount],
                occurredAt: now()->toImmutable(),
            ));
        } catch (Throwable $exception) {
            Log::error('invoicing-own.deadline.audit_failed', ['tenant_id' => $tenantId, 'report_id' => $report->id, 'error' => $exception::class]);

            return false;
        }

        $alert->forceFill(['completed_at' => now()])->save();

        return true;
    }

    /**
     * @return list<DeadlineLevel>
     */
    private function precedingLevels(DeadlineLevel $level): array
    {
        return match ($level) {
            DeadlineLevel::Urgent => [DeadlineLevel::Stuck, DeadlineLevel::Blocking],
            DeadlineLevel::Blocking => [DeadlineLevel::Stuck],
            default => [],
        };
    }

    private function alertFor(int $tenantId, OwnTaxReport $report, DeadlineLevel $level, CarbonImmutable $startedAt, bool $completed): OwnDeadlineAlert
    {
        $key = ['report_id' => $report->id, 'level' => $level->value, 'clock_started_at' => $startedAt];
        $existing = OwnDeadlineAlert::query()->where('tenant_id', $tenantId)->where($key)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return OwnDeadlineAlert::query()->create([
                ...$key,
                'tenant_id' => $tenantId,
                'delivered_to' => [],
                'completed_at' => $completed ? now() : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return OwnDeadlineAlert::query()->where('tenant_id', $tenantId)->where($key)->firstOrFail();
        }
    }

    private function deliver(int $tenantId, OwnDeadlineAlert $alert, DeadlineLevel $level, string $number, int $amount): bool
    {
        $delivered = $alert->delivered_to ?? [];
        $complete = true;

        try {
            $owners = $this->owners->of($tenantId);
        } catch (Throwable $exception) {
            Log::error('invoicing-own.deadline.recipients_failed', ['tenant_id' => $tenantId, 'alert_id' => $alert->id, 'error' => $exception::class]);

            return false;
        }

        foreach ($owners as $owner) {
            if (in_array($owner->id, $delivered, true)) {
                continue;
            }

            try {
                $this->notifications->send($owner, $this->notification($owner, $tenantId, $level, $number, $amount), $tenantId);
            } catch (Throwable $exception) {
                $complete = false;
                Log::error('invoicing-own.deadline.notice_failed', ['tenant_id' => $tenantId, 'alert_id' => $alert->id, 'recipient_id' => $owner->id, 'error' => $exception::class]);

                continue;
            }

            $delivered[] = $owner->id;
            $alert->forceFill(['delivered_to' => $delivered])->save();
        }

        return $complete;
    }

    private function notification(User $owner, int $tenantId, DeadlineLevel $level, string $number, int $amount): ReportingDeadlineNotification
    {
        $notification = new ReportingDeadlineNotification($level, $number, $amount);
        $locale = $owner->preferredLocale() ?? $this->locales->forTenant((string) $tenantId);

        return $locale === null ? $notification : $notification->locale($locale);
    }
}
