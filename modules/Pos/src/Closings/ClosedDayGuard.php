<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\Pos\Models\DailyClosing;
use Illuminate\Database\QueryException;

final readonly class ClosedDayGuard
{
    private const int NEIGHBOUR_DAYS = 2;

    private const int RECORD_CHANGED = 1020;

    private const int MAX_STEPS = 366;

    public function __construct(
        private SubmittedDayLookup $submitted,
        private TenantTimezone $timezones,
        private TenantContext $tenantContext,
    ) {}

    public function isClosed(int $locationId, CarbonImmutable $at): bool
    {
        return $this->closedWindowEnd($locationId, $at) instanceof CarbonImmutable
            || $this->submitted->isSubmitted($locationId, $at);
    }

    public function isClosedUnderLock(int $locationId, CarbonImmutable $at, ?string $connection = null): bool
    {
        try {
            return $this->closedWindowEnd($locationId, $at, true, $connection) instanceof CarbonImmutable
                || $this->submitted->isSubmitted($locationId, $at);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === self::RECORD_CHANGED) {
                return true;
            }

            throw $exception;
        }
    }

    public function firstOpenInstant(int $locationId, CarbonImmutable $at): ?CarbonImmutable
    {
        $instant = $at;

        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            $end = $this->closedWindowEnd($locationId, $instant) ?? $this->submittedDayEnd($locationId, $instant);

            if (! $end instanceof CarbonImmutable) {
                return $instant;
            }

            $instant = $end;
        }

        return null;
    }

    private function submittedDayEnd(int $locationId, CarbonImmutable $at): ?CarbonImmutable
    {
        if (! $this->submitted->isSubmitted($locationId, $at)) {
            return null;
        }

        $timezone = $this->timezones->forTenant((int) ($this->tenantContext->currentTenantId() ?? 0));
        $date = $at->setTimezone($timezone)->toDateString();

        return ClosingWindow::ofDays($timezone, $date, $date)->endsAt;
    }

    private function closedWindowEnd(int $locationId, CarbonImmutable $at, bool $locking = false, ?string $connection = null): ?CarbonImmutable
    {
        $query = DailyClosing::on($connection)
            ->whereIn('scope_key', [DailyClosingService::scopeKey(null), DailyClosingService::scopeKey($locationId)])
            ->whereBetween('closing_date', [
                $at->subDays(self::NEIGHBOUR_DAYS)->toDateString(),
                $at->addDays(self::NEIGHBOUR_DAYS)->toDateString(),
            ]);

        $closings = $locking ? $query->sharedLock()->get() : $query->get();

        foreach ($closings as $closing) {
            $window = $closing->window();

            if ($at >= $window->startsAt && $at < $window->endsAt) {
                return $window->endsAt;
            }
        }

        return null;
    }
}
