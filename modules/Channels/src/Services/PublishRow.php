<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class PublishRow
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public int $id,
        public string $sku,
        public string $name,
        public ?string $category,
        public bool $selected,
        public string $state,
        public array $reasons,
        public bool $needsAttention,
    ) {}
}
