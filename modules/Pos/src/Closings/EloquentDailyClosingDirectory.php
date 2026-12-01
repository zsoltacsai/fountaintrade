<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Closings;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\DailyClosingData;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Models\DailyClosing;

final readonly class EloquentDailyClosingDirectory implements DailyClosingDirectory
{
    public function find(int|string $id): ?DailyClosingData
    {
        return DailyClosing::query()->find($id)?->toData();
    }

    public function recent(int $limit = 30): array
    {
        return array_values(DailyClosing::query()
            ->orderByDesc('closing_date')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (DailyClosing $closing): DailyClosingData => $closing->toData())
            ->all());
    }

    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(DailyClosing::query()
            ->whereBetween('closing_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('closing_date')
            ->orderBy('id')
            ->get()
            ->map(static fn (DailyClosing $closing): DailyClosingData => $closing->toData())
            ->all());
    }
}
