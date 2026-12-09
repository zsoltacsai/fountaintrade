<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use RuntimeException;

final class ProviderRequestFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $status = null)
    {
        parent::__construct('Payment provider request failed: '.$reason);
    }

    public static function unreachable(): self
    {
        return new self('unreachable');
    }

    public static function status(int $status, ?string $code): self
    {
        return new self($code !== null && preg_match('/^[a-z0-9_]{1,64}$/', $code) === 1 ? $code : 'http_'.$status, $status);
    }

    public static function malformed(): self
    {
        return new self('malformed_response');
    }
}
