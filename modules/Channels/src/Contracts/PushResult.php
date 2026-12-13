<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class PushResult
{
    /**
     * @param  list<PushItemResult>  $items
     */
    public function __construct(public array $items, public ?int $retryAfterSeconds = null) {}

    public function resultFor(string $key): ?PushItemResult
    {
        foreach ($this->items as $item) {
            if ($item->key === $key) {
                return $item;
            }
        }

        return null;
    }
}
