<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use SensitiveParameter;

final readonly class FeedProfileCreated
{
    public function __construct(
        public int $id,
        #[SensitiveParameter] public string $url,
        #[SensitiveParameter] public ?string $stockUrl = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'url' => '[redacted]', 'stockUrl' => $this->stockUrl === null ? null : '[redacted]'];
    }
}
