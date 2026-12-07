<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class CookieDefinition
{
    public function __construct(
        public string $name,
        public ConsentCategory $category,
        public string $purposeKey,
        public string $lifetimeKey,
        public ?string $provider = null,
    ) {}
}
