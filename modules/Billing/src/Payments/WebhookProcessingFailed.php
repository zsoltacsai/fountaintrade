<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use RuntimeException;

final class WebhookProcessingFailed extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('The webhook event could not be processed.');
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
