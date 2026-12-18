<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Operations;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\InvoicingOwn\Contracts\DurationSummary;
use FountainTrade\InvoicingOwn\Contracts\OwnOperations;
use FountainTrade\InvoicingOwn\Contracts\OwnOperationsReport;
use FountainTrade\InvoicingOwn\Contracts\OwnTenantQueue;
use FountainTrade\InvoicingOwn\Pdf\PendingOwnPdfs;
use Illuminate\Support\Facades\DB;

final readonly class EloquentOwnOperations implements OwnOperations
{
    private const int MAX_TENANTS = 200;

    private const int MAX_SAMPLES = 5000;

    public function __construct(private PendingOwnPdfs $pdfs) {}

    public function report(int $hours): OwnOperationsReport
    {
        $now = CarbonImmutable::now();
        $since = $now->subHours(max(1, $hours));
        $queues = $this->queues($now);

        return new OwnOperationsReport(
            windowHours: max(1, $hours),
            pending: array_sum(array_map(static fn (OwnTenantQueue $queue): int => $queue->pending, $queues)),
            rejected: array_sum(array_map(static fn (OwnTenantQueue $queue): int => $queue->rejected, $queues)),
            halted: array_sum(array_map(static fn (OwnTenantQueue $queue): int => $queue->halted, $queues)),
            oldestPendingAgeSeconds: $this->oldest(array_map(static fn (OwnTenantQueue $queue): ?int => $queue->oldestPendingAgeSeconds, $queues)),
            tenants: array_slice(array_values(array_filter($queues, static fn (OwnTenantQueue $queue): bool => $queue->pending + $queue->rejected + $queue->halted > 0 || $queue->issuanceBlocked)), 0, self::MAX_TENANTS),
            pendingPdfs: $this->pdfs->count(),
            oldestPendingPdfAgeSeconds: $this->pdfs->oldestAgeSeconds(),
            issueToAccepted: $this->summary($this->issueToAcceptedSeconds($since)),
            pdfCompletion: $this->summary($this->pdfCompletionSeconds($since)),
            blockedTenants: DB::table('invoicing_own_settings')->whereNotNull('issuance_blocked_at')->count(),
        );
    }

    /**
     * @return list<OwnTenantQueue>
     */
    private function queues(CarbonImmutable $now): array
    {
        $pendingStates = [
            TaxReportingState::Pending->value,
            TaxReportingState::Submitting->value,
            TaxReportingState::AwaitingResult->value,
            TaxReportingState::RetryLater->value,
            TaxReportingState::Unknown->value,
        ];

        $rows = DB::table('invoicing_own_tax_reports')
            ->whereIn('status', [...$pendingStates, TaxReportingState::Rejected->value, TaxReportingState::Halted->value])
            ->selectRaw('tenant_id, status, count(*) as total, min(created_at) as oldest')
            ->groupBy('tenant_id', 'status')
            ->get();

        $blocked = DB::table('invoicing_own_settings')->whereNotNull('issuance_blocked_at')->pluck('tenant_id')->map(static fn (mixed $id): int => (int) $id)->all();

        $perTenant = [];

        foreach ($rows as $row) {
            $tenantId = (int) $row->tenant_id;
            $perTenant[$tenantId] ??= ['pending' => 0, 'rejected' => 0, 'halted' => 0, 'oldest' => null];
            $count = (int) $row->total;

            if ($row->status === TaxReportingState::Rejected->value) {
                $perTenant[$tenantId]['rejected'] += $count;
            } elseif ($row->status === TaxReportingState::Halted->value) {
                $perTenant[$tenantId]['halted'] += $count;
            } else {
                $perTenant[$tenantId]['pending'] += $count;
                $created = CarbonImmutable::parse((string) $row->oldest);
                $perTenant[$tenantId]['oldest'] = $perTenant[$tenantId]['oldest'] === null || $created->lt($perTenant[$tenantId]['oldest']) ? $created : $perTenant[$tenantId]['oldest'];
            }
        }

        foreach ($blocked as $tenantId) {
            $perTenant[$tenantId] ??= ['pending' => 0, 'rejected' => 0, 'halted' => 0, 'oldest' => null];
        }

        uasort($perTenant, static fn (array $a, array $b): int => [$b['halted'], $b['rejected'], $b['pending']] <=> [$a['halted'], $a['rejected'], $a['pending']]);

        $queues = [];

        foreach ($perTenant as $tenantId => $tenant) {
            $queues[] = new OwnTenantQueue(
                $tenantId,
                $tenant['pending'],
                $tenant['rejected'],
                $tenant['halted'],
                $tenant['oldest'] === null ? null : max(0, (int) $tenant['oldest']->diffInSeconds($now, true)),
                in_array($tenantId, $blocked, true),
            );
        }

        return $queues;
    }

    /**
     * @return list<int>
     */
    private function issueToAcceptedSeconds(CarbonImmutable $since): array
    {
        $rows = DB::table('invoicing_own_tax_reports as r')
            ->join('invoicing_own_documents as d', 'd.id', '=', 'r.document_id')
            ->whereNotNull('r.accepted_at')
            ->where('r.accepted_at', '>=', $since)
            ->orderByDesc('r.accepted_at')
            ->limit(self::MAX_SAMPLES)
            ->get(['d.issued_at', 'r.accepted_at']);

        return $this->durations(array_values($rows->all()), 'issued_at', 'accepted_at');
    }

    /**
     * @return list<int>
     */
    private function pdfCompletionSeconds(CarbonImmutable $since): array
    {
        $rows = DB::table('invoicing_own_document_files as f')
            ->join('invoicing_own_documents as d', 'd.id', '=', 'f.document_id')
            ->where('f.rendered_at', '>=', $since)
            ->orderByDesc('f.rendered_at')
            ->limit(self::MAX_SAMPLES)
            ->get(['d.issued_at', 'f.rendered_at']);

        return $this->durations(array_values($rows->all()), 'issued_at', 'rendered_at');
    }

    /**
     * @param  list<object>  $rows
     * @return list<int>
     */
    private function durations(array $rows, string $from, string $to): array
    {
        $durations = [];

        foreach ($rows as $row) {
            $durations[] = max(0, (int) CarbonImmutable::parse((string) $row->{$from})->diffInSeconds(CarbonImmutable::parse((string) $row->{$to}), true));
        }

        return $durations;
    }

    /**
     * @param  list<int>  $durations
     */
    private function summary(array $durations): DurationSummary
    {
        if ($durations === []) {
            return new DurationSummary(0, null, null);
        }

        sort($durations);
        $count = count($durations);

        return new DurationSummary($count, $durations[(int) ceil($count * 0.5) - 1], $durations[(int) ceil($count * 0.95) - 1]);
    }

    /**
     * @param  list<int|null>  $ages
     */
    private function oldest(array $ages): ?int
    {
        $known = array_filter($ages, static fn (?int $age): bool => $age !== null);

        return $known === [] ? null : max($known);
    }
}
