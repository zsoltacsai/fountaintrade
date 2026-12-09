<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use Carbon\CarbonImmutable;

final readonly class OfflineReturnInput
{
    /**
     * @param  list<OfflineFlag>  $flags
     */
    public function __construct(
        public int $deviceId,
        public string $clientUuid,
        public int $deviceSequence,
        public string $receiptNumber,
        public CarbonImmutable $deviceCompletedAt,
        public CarbonImmutable $returnedAt,
        public array $flags = [],
    ) {}
}
