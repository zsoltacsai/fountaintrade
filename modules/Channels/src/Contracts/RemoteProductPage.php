<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class RemoteProductPage
{
    /**
     * @param  list<RemoteProduct>  $items
     */
    public function __construct(public array $items, public ?string $nextCursor = null) {}
}
