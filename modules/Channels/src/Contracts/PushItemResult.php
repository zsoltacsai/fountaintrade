<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class PushItemResult
{
    public function __construct(public string $key, public PushStatus $status, public ?string $errorCode = null, public ?string $externalId = null) {}

    public static function ok(string $key, ?string $externalId = null): self
    {
        return new self($key, PushStatus::Ok, null, $externalId);
    }

    public static function retryable(string $key, string $errorCode): self
    {
        return new self($key, PushStatus::Retryable, $errorCode);
    }

    public static function rejected(string $key, string $errorCode): self
    {
        return new self($key, PushStatus::Rejected, $errorCode);
    }
}
