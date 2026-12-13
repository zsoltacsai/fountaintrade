<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class ReadinessIssue
{
    public function __construct(
        public string $code,
        public string $translationKey,
    ) {}
}
