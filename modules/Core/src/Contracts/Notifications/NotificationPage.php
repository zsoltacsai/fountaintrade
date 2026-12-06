<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Notifications;

final readonly class NotificationPage
{
    /**
     * @param  list<NotificationItem>  $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public bool $hasMore,
    ) {}
}
