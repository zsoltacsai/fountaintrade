<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Http;

final readonly class WooCommerceResponse
{
    /**
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(public array $body, public ?int $totalPages) {}
}
