<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class ProfileViolation
{
    public function __construct(
        public string $field,
        public string $code,
    ) {}
}
