<?php

declare(strict_types=1);

namespace App\Monitoring;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\AuthorityHealth;
use FountainTrade\Invoicing\Contracts\Country\AuthorityHealthReport;
use FountainTrade\Invoicing\Contracts\Operations\DeliveryHealth;
use FountainTrade\Invoicing\Contracts\Operations\DeliveryHealthReport;
use FountainTrade\InvoicingOwn\Contracts\DurationSummary;
use FountainTrade\InvoicingOwn\Contracts\OwnOperations;
use FountainTrade\InvoicingOwn\Contracts\OwnOperationsReport;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\DB;

final readonly class InvoicingOperations
{
    public const int WINDOW_HOURS = 24;

    private const int CACHE_SECONDS = 60;

    private const string CACHE_KEY = 'monitoring:invoicing-operations';

    public function __construct(
        private OwnOperations $own,
        private AuthorityHealth $authority,
        private DeliveryHealth $delivery,
        private CacheRepository $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function metrics(): array
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $metrics = $this->summary($this->own->report(self::WINDOW_HOURS), $this->authority->report(self::WINDOW_HOURS), $this->delivery->report($this->since()));
        $this->cache->put(self::CACHE_KEY, $metrics, self::CACHE_SECONDS);

        return $metrics;
    }

    /**
     * @return array{metrics: array<string, mixed>, tenants: list<array<string, mixed>>, outages: list<array<string, mixed>>, delivery_tenants: list<array<string, mixed>>}
     */
    public function overview(): array
    {
        $own = $this->own->report(self::WINDOW_HOURS);
        $authority = $this->authority->report(self::WINDOW_HOURS);
        $delivery = $this->delivery->report($this->since());

        $ids = array_values(array_unique([
            ...array_map(static fn ($queue): int => $queue->tenantId, $own->tenants),
            ...array_filter(array_map(static fn ($outage): ?int => $outage->tenantId, $authority->openOutages), static fn (?int $id): bool => $id !== null),
            ...array_map(static fn ($tenant): int => $tenant->tenantId, $delivery->tenants),
        ]));

        $names = $ids === [] ? [] : DB::table('tenants')->whereIn('id', $ids)->pluck('name', 'id')->all();

        return [
            'metrics' => $this->summary($own, $authority, $delivery),
            'tenants' => array_map(static fn ($queue): array => [
                'tenant_id' => $queue->tenantId,
                'tenant' => (string) ($names[$queue->tenantId] ?? ''),
                'pending' => $queue->pending,
                'rejected' => $queue->rejected,
                'halted' => $queue->halted,
                'oldest_pending_age_seconds' => $queue->oldestPendingAgeSeconds,
                'issuance_blocked' => $queue->issuanceBlocked,
            ], $own->tenants),
            'outages' => array_map(static fn ($outage): array => [
                'environment' => $outage->environment,
                'scope' => $outage->tenantId === null ? 'platform' : 'tenant',
                'tenant_id' => $outage->tenantId,
                'tenant' => $outage->tenantId === null ? '' : (string) ($names[$outage->tenantId] ?? ''),
                'started_at' => $outage->startedAt->toIso8601String(),
            ], $authority->openOutages),
            'delivery_tenants' => array_map(static fn ($tenant): array => [
                'tenant_id' => $tenant->tenantId,
                'tenant' => (string) ($names[$tenant->tenantId] ?? ''),
                'handed_over' => $tenant->handedOver,
                'bounced' => $tenant->bounced,
                'complained' => $tenant->complained,
            ], $delivery->tenants),
        ];
    }

    private function since(): CarbonImmutable
    {
        return CarbonImmutable::now()->subHours(self::WINDOW_HOURS);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(OwnOperationsReport $own, AuthorityHealthReport $authority, DeliveryHealthReport $delivery): array
    {
        return [
            'window_hours' => self::WINDOW_HOURS,
            'tax_reports' => [
                'pending' => $own->pending,
                'oldest_pending_age_seconds' => $own->oldestPendingAgeSeconds,
                'rejected' => $own->rejected,
                'halted' => $own->halted,
                'blocked_tenants' => $own->blockedTenants,
            ],
            'issue_to_accepted_seconds' => $this->duration($own->issueToAccepted),
            'pdf' => [
                'pending' => $own->pendingPdfs,
                'oldest_pending_age_seconds' => $own->oldestPendingPdfAgeSeconds,
                'alert_after_seconds' => max(60, (int) config('invoicing-own.pdf.pending_alert_minutes') * 60),
                'completion_seconds' => $this->duration($own->pdfCompletion),
            ],
            'nav' => [
                'breaker_open' => $authority->breakerOpen(),
                'operations' => array_map(static fn ($stat): array => [
                    'operation' => $stat->operation,
                    'total' => $stat->total,
                    'failed' => $stat->failed,
                    'error_rate_percent' => $stat->errorRatePercent(),
                ], $authority->operations),
            ],
            'delivery' => [
                'handed_over' => $delivery->handedOver,
                'delivered' => $delivery->delivered,
                'bounced' => $delivery->bounced,
                'complained' => $delivery->complained,
                'bounce_rate_percent' => $delivery->bounceRatePercent(),
            ],
        ];
    }

    /**
     * @return array{samples: int, median: int|null, p95: int|null}
     */
    private function duration(DurationSummary $summary): array
    {
        return ['samples' => $summary->samples, 'median' => $summary->medianSeconds, 'p95' => $summary->p95Seconds];
    }
}
