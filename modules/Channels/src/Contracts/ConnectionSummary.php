<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

final readonly class ConnectionSummary
{
    public function __construct(
        public int $id,
        public string $connector,
        public string $name,
        public ConnectionStatus $status,
        public ConnectionMode $mode,
        public string $baseUrl,
        public ?string $storeName,
        public ?string $storeCurrency,
        public ?string $credentialsFingerprint,
        public ?CarbonImmutable $lastVerifiedAt,
        public ?string $pausedReason,
    ) {}
}
