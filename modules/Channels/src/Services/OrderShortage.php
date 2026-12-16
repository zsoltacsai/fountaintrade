<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class OrderShortage
{
    public function __construct(public int $productId, public string $requested, public string $available) {}
}
