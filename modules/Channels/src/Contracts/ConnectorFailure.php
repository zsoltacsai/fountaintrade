<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use RuntimeException;

final class ConnectorFailure extends RuntimeException
{
    public function __construct(public readonly ConnectorFailureReason $reason, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct('Channel connector failure: '.$reason->value);
    }

    public static function of(ConnectorFailureReason $reason, ?int $retryAfterSeconds = null): self
    {
        return new self($reason, $retryAfterSeconds);
    }
}
