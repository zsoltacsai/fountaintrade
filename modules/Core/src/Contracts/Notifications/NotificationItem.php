<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Notifications;

use Carbon\CarbonImmutable;

final readonly class NotificationItem
{
    public function __construct(
        public string $id,
        public string $title,
        public string $body,
        public ?string $url,
        public ?CarbonImmutable $readAt,
        public CarbonImmutable $createdAt,
    ) {}

    public function isRead(): bool
    {
        return $this->readAt instanceof CarbonImmutable;
    }
}
