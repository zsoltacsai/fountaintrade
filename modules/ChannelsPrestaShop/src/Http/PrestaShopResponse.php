<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop\Http;

final readonly class PrestaShopResponse
{
    /**
     * @param  array<array-key, mixed>  $json
     */
    public function __construct(public int $status, public array $json, public string $body, public ?string $version, public ?string $errorCode = null) {}
}
