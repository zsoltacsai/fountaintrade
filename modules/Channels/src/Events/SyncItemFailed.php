<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Events;

use Carbon\CarbonImmutable;

final readonly class SyncItemFailed
{
    public function __construct(
        public int $tenantId,
        public int $connectionId,
        public int $linkId,
        public string $kind,
        public string $errorCode,
        public CarbonImmutable $occurredAt,
    ) {}
}
