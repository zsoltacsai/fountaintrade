<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Models\SyncRun;

final readonly class WizardRun
{
    /**
     * @param  array<string, int>  $summary
     */
    public function __construct(
        public int $id,
        public int $connectionId,
        public string $status,
        public int $itemsTotal,
        public array $summary,
        public ?string $errorCode,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $finishedAt,
    ) {}

    public static function of(SyncRun $run): self
    {
        return new self(
            id: $run->id,
            connectionId: $run->connection_id,
            status: $run->status,
            itemsTotal: $run->items_total ?? 0,
            summary: $run->summary ?? [],
            errorCode: $run->error_code,
            startedAt: $run->started_at,
            finishedAt: $run->finished_at,
        );
    }
}
