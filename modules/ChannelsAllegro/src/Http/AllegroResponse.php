<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro\Http;

final readonly class AllegroResponse
{
    /**
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(public int $status, public array $body) {}
}
