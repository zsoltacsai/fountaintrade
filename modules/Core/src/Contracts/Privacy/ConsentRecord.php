<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

final readonly class ConsentRecord
{
    /**
     * @param  array<string, bool>  $categories
     */
    public function __construct(
        public int $id,
        public array $categories,
        public string $policyVersion,
        public string $source,
        public bool $globalPrivacyControl,
        public CarbonImmutable $recordedAt,
    ) {}
}
