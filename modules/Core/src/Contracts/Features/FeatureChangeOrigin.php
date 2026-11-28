<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

final readonly class FeatureChangeOrigin
{
    public function __construct(
        public string $actor,
        public string $source,
        public ?string $reason = null,
    ) {}
}
