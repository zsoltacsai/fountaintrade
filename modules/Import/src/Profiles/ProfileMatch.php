<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileMatch
{
    public function __construct(
        public ImportProfile $profile,
        public int $headerRow,
        public int $matched,
    ) {}
}
