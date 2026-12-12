<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class RemoteOrderPage
{
    /**
     * @param  list<RemoteOrder>  $items
     */
    public function __construct(public array $items, public ?string $nextCursor = null) {}
}
