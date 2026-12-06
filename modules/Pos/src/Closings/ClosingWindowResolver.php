<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\InvalidDailyClosing;
use FountainTrade\Pos\Models\DailyClosing;

final readonly class ClosingWindowResolver
{
    private const int NEIGHBOUR_DAYS = 2;

    public function __construct(private TenantTimezone $timezones) {}

    public function today(int $tenantId): CarbonImmutable
    {
        $date = CarbonImmutable::now($this->timezones->forTenant($tenantId))->toDateString();

        return CarbonImmutable::createFromFormat('!Y-m-d', $date, (string) config('app.timezone'));
    }

    public function forRange(int $tenantId, CarbonImmutable $from, CarbonImmutable $to): ClosingWindow
    {
        return ClosingWindow::ofDays($this->timezones->forTenant($tenantId), $from->toDateString(), $to->toDateString());
    }

    /**
     * @throws InvalidDailyClosing
     */
    public function forClosing(int $tenantId, CarbonImmutable $date, string $scopeKey): ClosingWindow
    {
        $dateString = $date->toDateString();

        $existing = DailyClosing::query()
            ->where('scope_key', $scopeKey)
            ->whereDate('closing_date', $dateString)
            ->first();

        if ($existing !== null) {
            return $existing->window();
        }

        $legacyCutoff = DailyClosing::query()
            ->where('scope_key', $scopeKey)
            ->whereNull('timezone')
            ->max('closing_date');

        if (is_string($legacyCutoff) && $dateString <= substr($legacyCutoff, 0, 10)) {
            return ClosingWindow::legacyDay($dateString);
        }

        $window = ClosingWindow::ofDays($this->timezones->forTenant($tenantId), $dateString, $dateString);

        $neighbours = DailyClosing::query()
            ->where('scope_key', $scopeKey)
            ->whereBetween('closing_date', [
                $date->subDays(self::NEIGHBOUR_DAYS)->toDateString(),
                $date->addDays(self::NEIGHBOUR_DAYS)->toDateString(),
            ])
            ->orderBy('closing_date')
            ->get();

        foreach ($neighbours as $neighbour) {
            $other = $neighbour->window();

            if (! $other->overlaps($window)) {
                continue;
            }

            if ($other->startsAt <= $window->startsAt) {
                $window = $window->withStart($other->endsAt);
            } elseif ($other->endsAt >= $window->endsAt) {
                $window = $window->withEnd($other->startsAt);
            } else {
                throw InvalidDailyClosing::windowOverlapsExisting();
            }
        }

        if ($window->isEmpty()) {
            throw InvalidDailyClosing::windowOverlapsExisting();
        }

        return $window;
    }
}
