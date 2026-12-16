<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Profile;

final readonly class ProfileWarning
{
    public function __construct(
        public string $field,
        public string $code,
    ) {}
}
