<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

use Carbon\CarbonImmutable;

final readonly class DpaAcceptance
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public ?int $userId,
        public string $version,
        public string $regime,
        public string $annex,
        public string $locale,
        public string $documentHash,
        public string $source,
        public CarbonImmutable $acceptedAt,
    ) {}
}
