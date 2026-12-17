<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class RemoteWebhook
{
    public function __construct(public string $externalId, public string $topic, public bool $active, public ?string $deliveryUrl = null) {}
}
