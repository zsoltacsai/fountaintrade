<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Numbering;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Providers\OwnManagementGate;
use Illuminate\Support\Facades\DB;

final readonly class OwnSeriesManager
{
    public const int MAX_SERIES_PER_TENANT = 100;

    public function __construct(
        private TenantContext $tenants,
        private TenantTimezone $timezones,
        private OwnInvoicerActivation $activation,
        private AuditLog $audit,
        private OwnManagementGate $management,
    ) {}

    public function numberingConfirmed(): bool
    {
        return config('app.env') !== 'production' || config('invoicing-own.numbering_confirmed') === true;
    }

    /**
     * @throws NumberingRefused
     */
    private function assertMayManage(int $actorId): void
    {
        $blocker = $this->management->blocker($actorId);

        if ($blocker !== null) {
            throw NumberingRefused::because($blocker);
        }
    }

    /**
     * @return list<OwnSeries>
     */
    public function all(): array
    {
        return array_values(OwnSeries::query()->orderBy('id')->limit(self::MAX_SERIES_PER_TENANT)->get()->all());
    }

    public function open(): ?OwnSeries
    {
        return OwnSeries::query()->whereNull('closed_at')->orderBy('id')->first();
    }

    /**
     * @throws NumberingRefused
     */
    public function openSeries(int $actorId, string $prefix, ?string $pattern, ?int $year, ?int $width): OwnSeries
    {
        $this->assertMayManage($actorId);

        $pattern ??= OwnNumberFormat::DEFAULT_PATTERN;
        $width ??= OwnNumberFormat::DEFAULT_WIDTH;
        $tenantId = (int) $this->tenants->currentTenantId();

        if (! $this->numberingConfirmed()) {
            throw NumberingRefused::because('numbering_not_confirmed');
        }

        if (! OwnNumberFormat::validPrefix($prefix) || ! OwnNumberFormat::validPattern($pattern) || $width < 1 || $width > OwnNumberFormat::MAX_WIDTH) {
            throw NumberingRefused::because('invalid_numbering');
        }

        if (OwnNumberFormat::usesYear($pattern) !== ($year !== null)) {
            throw NumberingRefused::because('year_mismatch');
        }

        $profile = $this->activation->sellerProfile();

        if ($profile === null || ! $this->activation->isActive()) {
            throw NumberingRefused::because('not_activated');
        }

        $longest = OwnNumberFormat::render($pattern, $prefix, $year, OwnNumberFormat::largestSequence($width), $width);

        if (! $profile->numbering()->accepts($longest)) {
            throw NumberingRefused::because('profile_rejects_numbering');
        }

        $series = DB::transaction(function () use ($tenantId, $actorId, $prefix, $pattern, $year, $width): OwnSeries {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');

            if ($this->open() !== null) {
                throw NumberingRefused::because('open_series_exists');
            }

            if (OwnSeries::query()->where('prefix', $prefix)->exists()) {
                throw NumberingRefused::because('prefix_taken');
            }

            if (OwnSeries::query()->count() >= self::MAX_SERIES_PER_TENANT) {
                throw NumberingRefused::because('too_many_series');
            }

            return OwnSeries::query()->create([
                'prefix' => $prefix,
                'pattern' => $pattern,
                'sequence_width' => $width,
                'year' => $year,
                'next_sequence' => 1,
                'opened_at' => now(),
                'opened_by' => $actorId,
            ]);
        });

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.series.opened',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_own_series',
            subjectId: $series->id,
            context: ['prefix' => $prefix, 'pattern' => $pattern, 'year' => $year, 'sequence_width' => $width, 'time_zone' => $this->timezones->forTenant($tenantId)],
            occurredAt: now()->toImmutable(),
        ));

        return $series;
    }

    /**
     * @throws NumberingRefused
     */
    public function close(int $actorId, int $seriesId): OwnSeries
    {
        $this->assertMayManage($actorId);

        $tenantId = (int) $this->tenants->currentTenantId();

        $series = DB::transaction(function () use ($tenantId, $seriesId): OwnSeries {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $series = OwnSeries::query()->whereKey($seriesId)->lockForUpdate()->first();

            if ($series === null) {
                throw NumberingRefused::because('series_not_found');
            }

            if (! $series->isOpen()) {
                throw NumberingRefused::because('series_closed');
            }

            $series->forceFill(['closed_at' => now()])->save();

            return $series;
        });

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.series.closed',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_own_series',
            subjectId: $series->id,
            context: ['prefix' => $series->prefix, 'next_sequence' => $series->next_sequence],
            occurredAt: now()->toImmutable(),
        ));

        return $series;
    }
}
